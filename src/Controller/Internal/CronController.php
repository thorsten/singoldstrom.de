<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Entity\ImportRun;
use App\Enum\ImportStatus;
use App\Estimation\IrradianceUpdater;
use App\EvShare\EvShareUpdater;
use App\Grid\ForecastUpdater;
use App\Grid\PowerMixUpdater;
use App\Review\ReferenceYearUpdater;
use App\Weather\WeatherUpdater;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * Called by all-inkl cronjobs (token as query parameter): irradiance every 15 minutes (the heat pump weather rides
 * along hourly, in January also last year's reference file), electric car share monthly.
 */
final readonly class CronController
{
    public function __construct(
        private IrradianceUpdater $updater,
        private EvShareUpdater $evShare,
        private WeatherUpdater $weather,
        private ReferenceYearUpdater $referenceYear,
        private PowerMixUpdater $powerMix,
        private ForecastUpdater $forecast,
        private LoggerInterface $logger,
    ) {}

    #[Route('/api/internal/cron/irradiance', name: 'internal_cron_irradiance', methods: ['GET', 'POST'])]
    public function irradiance(): JsonResponse
    {
        // A rate-limited run waits about a minute; finish it even if the cron caller gives up earlier
        ignore_user_abort(true);

        $response = self::response($this->updater->update());
        // The heat pump weather records its own ImportRun and must never change this response
        try {
            $this->weather->updateIfDue();
            // In January: last year's reference file for the year review
            $this->referenceYear->updateIfDue();
        } catch (Throwable $exception) {
            $this->logger->error('Weather or reference year update failed: {message}', [
                'message' => $exception->getMessage(),
            ]);
        }
        // The German power mix for /netz reports its own failure and must never change this response either
        try {
            $mix = $this->powerMix->updateIfDue();
            if (str_starts_with($mix, 'power mix failed')) {
                $this->logger->error($mix);
            }
        } catch (Throwable $exception) {
            $this->logger->error('Power mix update failed: {message}', ['message' => $exception->getMessage()]);
        }
        // Germany's forecast for the day curve: the same rule
        try {
            $forecast = $this->forecast->updateIfDue();
            if (str_contains($forecast, 'failed')) {
                $this->logger->error($forecast);
            }
        } catch (Throwable $exception) {
            $this->logger->error('Forecast update failed: {message}', ['message' => $exception->getMessage()]);
        }

        return $response;
    }

    #[Route('/api/internal/cron/ev-share', name: 'internal_cron_ev_share', methods: ['GET', 'POST'])]
    public function evShare(): JsonResponse
    {
        return self::response($this->evShare->update());
    }

    private static function response(ImportRun $run): JsonResponse
    {
        $ok = ImportStatus::Success === $run->status;

        return new JsonResponse(
            [
                'status' => $run->status->value,
                'rowCount' => $run->rowCount,
                'message' => $run->message,
            ],
            $ok ? 200 : 502,
        );
    }
}
