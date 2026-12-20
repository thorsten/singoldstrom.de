<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Hydro\HydroProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Hydropower as installed capacity and expected annual yield, sum over all units.
 */
final readonly class HydroController
{
    public function __construct(
        private HydroProvider $hydro,
    ) {}

    #[Route('/api/hydro', name: 'api_hydro', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function hydro(): JsonResponse
    {
        $response = new JsonResponse(null);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($this->hydro->hydro());
    }
}
