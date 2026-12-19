<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\RecordsProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public, read-only endpoints of Phase 8: records, status, calendar, downloads.
 */
final readonly class OpenDataController
{
    public function __construct(
        private RecordsProvider $records,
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
}
