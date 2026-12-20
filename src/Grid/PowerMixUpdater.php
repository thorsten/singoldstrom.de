<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use App\Entity\GridMix;
use App\Repository\GridMixRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Runs inside the 15-minute cron and fetches the German power mix from Energy-Charts when the last fetch is older than
 * mix_refresh_minutes. Stores only steps in which every generation series has a value.
 */
final readonly class PowerMixUpdater
{
    private const string LOAD = 'Load';
    private const int RETENTION_DAYS = 2;

    /** The newest complete step is one to two hours old; the window has to reach across midnight */
    private const int WINDOW_HOURS = 6;

    public function __construct(
        private GridMixRepository $mixes,
        private EnergyChartsGridClient $client,
        private PowerMixGroups $groups,
        private EntityManagerInterface $entityManager,
        private LocalTime $time,
        #[Autowire('%app.grid.mix_refresh_minutes%')]
        private int $refreshMinutes,
    ) {}

    /**
     * @return string message for the log, empty if nothing was due
     */
    public function updateIfDue(): string
    {
        $latest = $this->mixes->findLatestFetchedAt();
        $now = $this->time->now();
        if (null !== $latest && ($now->getTimestamp() - $latest->getTimestamp()) < ($this->refreshMinutes * 60)) {
            return '';
        }

        try {
            $this->update();
        } catch (HttpClientException|RuntimeException $exception) {
            return 'power mix failed: ' . $exception->getMessage();
        }

        return 'power mix updated';
    }

    private function update(): void
    {
        $requestedAt = $this->time->now();
        $power = $this->client->publicPower(
            $requestedAt->modify(sprintf('-%d hours', self::WINDOW_HOURS)),
            $requestedAt,
        );
        $times = $power['times'];
        // Stored like every other timestamp: UTC wall time in a zone-less DATETIME column
        $now = $this->time->now()->setTimezone(new DateTimeZone('UTC'));
        $existing = $this->mixes->findIndexedBetween(
            new DateTimeImmutable('@' . min($times)),
            new DateTimeImmutable('@' . (max($times) + 1)),
        );

        $stored = 0;
        foreach ($times as $index => $timestamp) {
            $step = array_map(static fn(array $values): ?float => $values[$index] ?? null, $power['series']);
            $mix = $this->groups->group($step);
            if (null === $mix) {
                continue;
            }
            $row = $existing[$timestamp] ?? null;
            if (null === $row) {
                $row = new GridMix(new DateTimeImmutable('@' . $timestamp), $now);
                $this->entityManager->persist($row);
            }
            $row->record($mix, $step[self::LOAD] ?? null, $now);
            ++$stored;
        }
        if (0 === $stored) {
            throw new RuntimeException('Energy-Charts public power has no complete step');
        }
        $this->entityManager->flush();
        $this->mixes->deleteBefore($now->modify(sprintf('-%d days', self::RETENTION_DAYS)));
    }
}
