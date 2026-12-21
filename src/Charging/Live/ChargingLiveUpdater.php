<?php

declare(strict_types=1);

namespace App\Charging\Live;

use App\Api\LocalTime;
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
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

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
        private LocalTime $time,
        private LoggerInterface $logger,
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
        $staleBefore = $now->modify(sprintf('-%d hours', $this->staleHours));
        if ([] === $result['points'] && $this->points->countFetchedSince($staleBefore) > 0) {
            $run->fail('0 live charge points, keeping the stored state', $now);
            $this->importRuns->save($run);

            return $run;
        }

        $unmatched = $this->store($result['points'], $now);
        $this->cleanUp($now, $staleBefore);

        $count = count($result['points']);
        $run->succeed(
            $count,
            $now,
            sprintf(
                '%d live charge points, %d without a register station, %d skipped',
                $count,
                $unmatched,
                $result['skipped'],
            ),
        );
        $this->importRuns->save($run);

        return $run;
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
                    new ChargePointStatusChange($point->evseId, $point->status, $point->statusSince ?? $now),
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
