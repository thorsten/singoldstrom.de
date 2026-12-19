<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\HeatPump\HeatPumpProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Heat pump weather („Wärmepumpen-Wetter“): guide values from the hourly temperature.
 */
final readonly class HeatPumpController
{
    public function __construct(
        private HeatPumpProvider $heatPump,
    ) {}

    #[Route('/api/heat-pump', name: 'api_heat_pump', methods: ['GET'])]
    #[Cache(maxage: 900, public: true)]
    public function heatPump(): JsonResponse
    {
        $response = new JsonResponse(null);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($this->heatPump->heatPump());
    }
}
