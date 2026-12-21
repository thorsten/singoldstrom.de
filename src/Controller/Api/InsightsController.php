<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\AccuracyProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Evaluations beside the live dashboard: forecast accuracy, end of the EEG funding, orientation of the fleet.
 */
final readonly class InsightsController
{
    public function __construct(
        private AccuracyProvider $accuracy,
    ) {}

    /**
     * Floats stay floats (0.0 instead of 0), so clients get stable types.
     */
    private static function json(mixed $data): JsonResponse
    {
        $response = new JsonResponse(null);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($data);
    }

    #[Route('/api/accuracy', name: 'api_accuracy', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function accuracy(): JsonResponse
    {
        return self::json($this->accuracy->accuracy());
    }
}
