<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Api\LocalTime;
use App\Daily\DailyGenerationBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * One-off backfill of daily_generation on the server (all-inkl has no shell), in blocks of at most
 * app.daily.max_rebuild_days days. Protected by the import token (InternalTokenSubscriber).
 */
final readonly class DailyController
{
    public function __construct(
        private DailyGenerationBuilder $builder,
        private LocalTime $time,
        #[Autowire('%app.daily.max_rebuild_days%')]
        private int $maxDays,
    ) {}

    #[Route('/api/internal/daily/rebuild', name: 'internal_daily_rebuild', methods: ['POST'])]
    public function rebuild(Request $request): JsonResponse
    {
        $from = $this->time->parseDate($request->query->getString('from'));
        $to = $this->time->parseDate($request->query->getString('to', $this->time->today()->format('Y-m-d')));
        if (null === $from || null === $to || $to < $from) {
            return new JsonResponse([
                'status' => 'failed',
                'message' => 'Parameters "from" and "to" must be YYYY-MM-DD.',
            ], 400);
        }
        $days = (int) $from->diff($to)->days + 1;
        if ($days > $this->maxDays) {
            return new JsonResponse([
                'status' => 'failed',
                'message' => sprintf('At most %d days per call.', $this->maxDays),
            ], 400);
        }

        return new JsonResponse(['status' => 'success', 'days' => $this->builder->rebuildRange($from, $to)]);
    }
}
