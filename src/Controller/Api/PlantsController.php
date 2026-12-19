<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Plants\PlantProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Plant map (Phase 11): points allowed by the display rule plus the city-wide aggregate, as GeoJSON.
 */
final readonly class PlantsController
{
    public function __construct(
        private PlantProvider $plants,
    ) {}

    #[Route('/api/plants', name: 'api_plants', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function plants(): JsonResponse
    {
        $response = new JsonResponse(null);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);
        $response->setData($this->plants->featureCollection());
        $response->headers->set('Content-Type', 'application/geo+json');

        return $response;
    }
}
