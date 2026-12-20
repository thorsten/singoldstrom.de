<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\ComparisonProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Installed PV capacity per inhabitant: the city next to its neighbours and the district.
 */
final readonly class ComparisonController
{
    public function __construct(
        private ComparisonProvider $comparison,
    ) {}

    #[Route('/api/comparison', name: 'api_comparison', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function comparison(): JsonResponse
    {
        $response = new JsonResponse(null);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($this->comparison->comparison());
    }
}
