<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Charging\Live\ChargingLiveUpdater;
use App\Enum\ImportStatus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Called by its own all-inkl cronjob every 10 minutes (cron token as query parameter): live status of the charge
 * points from MobiData BW. Kept apart from the irradiance cron so a failure here never touches the estimate.
 */
final readonly class ChargingCronController
{
    public function __construct(
        private ChargingLiveUpdater $updater,
    ) {}

    #[Route('/api/internal/cron/charging', name: 'internal_cron_charging', methods: ['GET', 'POST'])]
    public function __invoke(): JsonResponse
    {
        ignore_user_abort(true);
        $run = $this->updater->update();

        return new JsonResponse(
            ['status' => $run->status->value, 'rowCount' => $run->rowCount, 'message' => $run->message],
            ImportStatus::Success === $run->status ? 200 : 502,
        );
    }
}
