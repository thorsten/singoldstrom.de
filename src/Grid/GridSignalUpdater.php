<?php

declare(strict_types=1);

namespace App\Grid;

use App\Api\LocalTime;
use App\Entity\GridSignal;
use App\Repository\GridSignalRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;

/**
 * Runs inside the 15-minute irradiance cron and fetches Energy-Charts only when due: no data yet, the last fetch is
 * older than refresh_hours, or it is after publish_hour and tomorrow has no price yet. Three requests per fetch; the
 * traffic light may fail on its own without losing prices and shares.
 */
final readonly class GridSignalUpdater
{
    public function __construct(
        private GridSignalRepository $signals,
        private EnergyChartsClient $client,
        private EntityManagerInterface $entityManager,
        private LocalTime $time,
        #[Autowire('%app.best_times.publish_hour%')]
        private int $publishHour,
        #[Autowire('%app.best_times.refresh_hours%')]
        private int $refreshHours,
        #[Autowire('%app.best_times.retention_days%')]
        private int $retentionDays,
        #[Autowire('%app.best_times.postal_code%')]
        private string $postalCode,
    ) {}

    /**
     * @return string suffix for the run message, empty if nothing was due
     */
    public function updateIfDue(): string
    {
        if (!$this->isDue()) {
            return '';
        }

        try {
            $trafficLightError = $this->update();
        } catch (HttpClientException|RuntimeException $exception) {
            return 'grid signals failed: ' . $exception->getMessage();
        }

        return null === $trafficLightError
            ? 'grid signals updated'
            : 'grid signals updated, traffic light failed: ' . $trafficLightError;
    }

    public function isDue(): bool
    {
        $now = $this->time->now();
        $latest = $this->signals->findLatestFetchedAt();
        if (null === $latest || ($now->getTimestamp() - $latest->getTimestamp()) >= ($this->refreshHours * 3600)) {
            return true;
        }

        [$from, $to] = $this->time->dayRange($this->time->today()->modify('+1 day'));

        return (int) $now->format('G') >= $this->publishHour && !$this->signals->hasPriceBetween($from, $to);
    }

    /**
     * @return string|null error of the traffic light request, null on success
     */
    private function update(): ?string
    {
        $today = $this->time->today();
        // Date-only bounds may be read as UTC or as exclusive: one day of margin on each side covers both local days
        $prices = $this->client->prices($today->modify('-1 day'), $today->modify('+2 days'));
        $shares = $this->client->renewableShares();
        // The traffic light is extra information: its failure must not cost the prices and shares
        $lights = [];
        $trafficLightError = null;
        try {
            $lights = $this->client->trafficLights($this->postalCode);
        } catch (HttpClientException|RuntimeException $exception) {
            $trafficLightError = $exception->getMessage();
        }
        $timestamps = array_keys($prices + $shares + $lights);
        if ([] === $timestamps) {
            throw new RuntimeException('Energy-Charts returned no values');
        }

        // Stored like every other timestamp: UTC wall time in a zone-less DATETIME column
        $now = $this->time->now()->setTimezone(new DateTimeZone('UTC'));
        $existing = $this->signals->findIndexedBetween(
            new DateTimeImmutable('@' . min($timestamps)),
            new DateTimeImmutable('@' . (max($timestamps) + 1)),
        );
        foreach ($timestamps as $timestamp) {
            $signal = $existing[$timestamp] ?? null;
            if (null === $signal) {
                $signal = new GridSignal(new DateTimeImmutable('@' . $timestamp), $now);
                $this->entityManager->persist($signal);
            }
            $price = $prices[$timestamp] ?? null;
            if (null !== $price) {
                $signal->recordPrice($price, $now);
            }
            $share = $shares[$timestamp] ?? null;
            if (null !== $share) {
                $signal->recordRenewableShare($share, $now);
            }
            $light = $lights[$timestamp] ?? null;
            if (null !== $light) {
                $signal->recordTrafficLight($light, $now);
            }
        }
        $this->entityManager->flush();
        $this->signals->deleteBefore($now->modify(sprintf('-%d days', $this->retentionDays)));

        return $trafficLightError;
    }
}
