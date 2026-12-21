<?php

declare(strict_types=1);

namespace App\Charging\Live;

use App\Api\LocalTime;
use App\Charging\Usage\ChargingUsageAggregator;
use App\Entity\ChargePointLive;
use App\Entity\ChargePointStatusChange;
use App\Entity\ImportRun;
use App\Enum\ChargePointStatus;
use App\Enum\ImportType;
use App\Repository\ChargePointLiveRepository;
use App\Repository\ChargePointStatusChangeRepository;
use App\Repository\ChargingStationRepository;
use App\Repository\ImportRunRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Throwable;

/**
 * Called every 10 minutes by its own cron: stores the live status of the charge points around the town, matches them
 * to the register stations and keeps every status change for app.charging.live_history_days.
 */
final readonly class ChargingLiveUpdater
{
    public function __construct(
        private ChargingLiveClient $client,
        private ChargePointLiveRepository $points,
        private ChargePointStatusChangeRepository $changes,
        private ChargingStationRepository $stations,
        private ImportRunRepository $importRuns,
        private EntityManagerInterface $entityManager,
        private ManagerRegistry $registry,
        private LocalTime $time,
        private LoggerInterface $logger,
        private ChargingUsageAggregator $aggregator,
        #[Autowire('%app.charging.live_match_m%')]
        private float $matchMeters,
        #[Autowire('%app.charging.live_address_match_m%')]
        private float $addressMatchMeters,
        #[Autowire('%app.charging.live_fast_kw%')]
        private float $fastKw,
        #[Autowire('%app.charging.live_stale_hours%')]
        private int $staleHours,
        #[Autowire('%app.charging.live_drop_days%')]
        private int $dropDays,
        #[Autowire('%app.charging.live_history_days%')]
        private int $historyDays,
    ) {}

    public function update(): ImportRun
    {
        // Stored like every other timestamp: UTC wall time in a zone-less DATETIME column
        $now = $this->time->now()->setTimezone(new DateTimeZone('UTC'));
        $run = new ImportRun(ImportType::ChargingLive, $now);
        try {
            $result = $this->client->fetch();
        } catch (RuntimeException|HttpException $exception) {
            $run->fail('MobiData BW: ' . $exception->getMessage(), $now);
            $this->importRuns->save($run);

            return $run;
        }
        $points = self::unique($result['points']);
        $staleBefore = $now->modify(sprintf('-%d hours', $this->staleHours));
        if ([] === $points && $this->points->countFetchedSince($staleBefore) > 0) {
            $run->fail('0 live charge points, keeping the stored state', $now);
            $this->importRuns->save($run);

            return $run;
        }

        try {
            $unmatched = $this->store($points, $now);
            $this->cleanUp($now, $staleBefore);
        } catch (DbalException|ORMException $exception) {
            return $this->databaseFailure($exception->getMessage(), $now);
        }

        $count = count($points);
        $run->succeed(
            $count,
            $now,
            sprintf(
                '%d live charge points, %d without a register station, %d skipped%s',
                $count,
                $unmatched,
                $result['skipped'],
                $this->aggregate($now),
            ),
        );
        $this->importRuns->save($run);

        return $run;
    }

    /**
     * Usage statistics of the finished days. A failure there must not turn the live status red.
     *
     * @return string addition to the message of the run
     */
    private function aggregate(DateTimeImmutable $now): string
    {
        try {
            $days = $this->aggregator->aggregatePending($now);
        } catch (Throwable $exception) {
            $this->registry->resetManager();
            $this->logger->error('Charging usage aggregation failed: {message}', [
                'message' => $exception->getMessage(),
            ]);

            return ', usage aggregation failed';
        }

        return $days > 0 ? sprintf(', %d days aggregated', $days) : '';
    }

    /**
     * The entity manager is closed after a database error, so the failure goes into a fresh one. Without this the
     * cron would answer HTTP 500 and /status would keep showing the last good run.
     */
    private function databaseFailure(string $message, DateTimeImmutable $now): ImportRun
    {
        $this->registry->resetManager();
        $this->logger->error('Charging live update failed: {message}', ['message' => $message]);
        $run = new ImportRun(ImportType::ChargingLive, $now);
        $run->fail('Database: ' . $message, $now);
        $this->importRuns->save($run);

        return $run;
    }

    /**
     * @param list<LiveChargePoint> $points
     *
     * @return list<LiveChargePoint> one per EVSE id; the one with the latest status time wins, the first on a tie
     */
    private static function unique(array $points): array
    {
        $byId = [];
        foreach ($points as $point) {
            $kept = $byId[$point->evseId] ?? null;
            if (null === $kept || self::seconds($point) > self::seconds($kept)) {
                $byId[$point->evseId] = $point;
            }
        }

        return array_values($byId);
    }

    private static function seconds(LiveChargePoint $point): int
    {
        return $point->statusSince?->getTimestamp() ?? 0;
    }

    /**
     * Time of a history row: the reported status time only if it lies after our last fetch of this point and not in
     * the future. Otherwise a row could lie before an older one (a point coming back after days reports an old time).
     */
    private static function changedAt(
        ?ChargePointLive $row,
        LiveChargePoint $point,
        DateTimeImmutable $now,
    ): DateTimeImmutable {
        $since = $point->statusSince;
        if (null === $row || null === $since || $since <= $row->fetchedAt || $since > $now) {
            return $now;
        }
        // Marked as unknown after the last fetch: that row was written later than fetchedAt, the reported time can
        // lie before it
        if (ChargePointStatus::Unknown === $row->status) {
            return $now;
        }

        return $since;
    }

    /**
     * @param list<LiveChargePoint> $points
     *
     * @return int points without a register station
     */
    private function store(array $points, DateTimeImmutable $now): int
    {
        $stations = $this->stations->findAll();
        $existing = $this->points->findAllIndexedByEvseId();
        $unmatched = 0;
        // Same order in every run: points of one location spread over several register stations the same way
        usort($points, static fn(LiveChargePoint $a, LiveChargePoint $b): int => strcmp($a->evseId, $b->evseId));
        $assigned = [];
        foreach ($points as $point) {
            $row = $existing[$point->evseId] ?? null;
            if (null === $row || $row->status !== $point->status) {
                $this->entityManager->persist(
                    new ChargePointStatusChange($point->evseId, $point->status, self::changedAt($row, $point, $now)),
                );
            }
            if (null === $row) {
                $row = new ChargePointLive($point->evseId, $now);
                $this->entityManager->persist($row);
                $existing[$point->evseId] = $row;
            }
            $stationId = StationMatcher::match(
                $point,
                $stations,
                $this->matchMeters,
                $this->addressMatchMeters,
                $this->fastKw,
                $assigned,
            );
            $row->record($point, $stationId, $now);
            if (null !== $stationId) {
                $assigned[$stationId] = ($assigned[$stationId] ?? 0) + 1;

                continue;
            }
            $unmatched++;
            $this->logger->info('Live charge point without register station: {evse} ({operator}, {street})', [
                'evse' => $point->evseId,
                'operator' => $point->operator,
                'street' => $point->street,
            ]);
        }
        // Written first: the stale query in cleanUp() reads fetched_at from the database
        $this->entityManager->flush();

        return $unmatched;
    }

    /**
     * Points missing for staleHours turn unknown, after dropDays they go; history older than historyDays goes.
     */
    private function cleanUp(DateTimeImmutable $now, DateTimeImmutable $staleBefore): void
    {
        foreach ($this->points->findFetchedBefore($staleBefore) as $row) {
            if (ChargePointStatus::Unknown === $row->status) {
                continue;
            }
            $row->markUnknown();
            $this->entityManager->persist(new ChargePointStatusChange($row->evseId, ChargePointStatus::Unknown, $now));
        }
        $this->entityManager->flush();
        $this->points->deleteFetchedBefore($now->modify(sprintf('-%d days', $this->dropDays)));
        $this->changes->deleteBefore($now->modify(sprintf('-%d days', $this->historyDays)));
    }
}
