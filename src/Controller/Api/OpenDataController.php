<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\LocalTime;
use App\Api\RecordsProvider;
use App\Calendar\BestTimesCalendar;
use App\Monitoring\SourceStatus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public, read-only endpoints of Phase 8: records, status, calendar, downloads.
 */
final readonly class OpenDataController
{
    public function __construct(
        private RecordsProvider $records,
        private SourceStatus $status,
        private LocalTime $time,
        private BestTimesCalendar $calendar,
    ) {}

    private static function json(mixed $data): JsonResponse
    {
        $response = new JsonResponse();
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($data);
    }

    #[Route('/api/records', name: 'api_records', methods: ['GET'])]
    #[Cache(maxage: 300, public: true)]
    public function records(): JsonResponse
    {
        return self::json($this->records->records());
    }

    #[Route('/api/status', name: 'api_status', methods: ['GET'])]
    #[Cache(maxage: 60, public: true)]
    public function status(): JsonResponse
    {
        return self::json([
            'sources' => $this->status->sources(),
            'checkedAt' => $this->time->format($this->time->now()),
        ]);
    }

    #[Route('/api/best-times.ics', name: 'api_best_times_ics', methods: ['GET'])]
    #[Cache(maxage: 1800, public: true)]
    public function bestTimesCalendar(Request $request): Response
    {
        return new Response($this->calendar->ics($request->getSchemeAndHttpHost()), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="singoldstrom-gruene-stunden.ics"',
        ]);
    }
}
