<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Entity\ImportRun;
use App\Enum\ImportStatus;
use App\Estimation\IrradianceUpdater;
use App\EvShare\EvShareUpdater;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Called by all-inkl cronjobs (token as query parameter): irradiance every 15 minutes, electric car share monthly.
 */
final readonly class CronController
{
    public function __construct(
        private IrradianceUpdater $updater,
        private EvShareUpdater $evShare,
    ) {}

    #[Route('/api/internal/cron/irradiance', name: 'internal_cron_irradiance', methods: ['GET', 'POST'])]
    public function irradiance(): JsonResponse
    {
        // A rate-limited run waits about a minute; finish it even if the cron caller gives up earlier
        ignore_user_abort(true);

        return self::response($this->updater->update());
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
