<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\CityMixProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Generation mix of the city: installed capacity by kind from the MaStR, solar with the current estimate.
 */
final readonly class CityMixController
{
    public function __construct(
        private CityMixProvider $mix,
    ) {}

    #[Route('/api/mix', name: 'api_mix', methods: ['GET'])]
    #[Cache(maxage: 900, public: true)]
    public function mix(): JsonResponse
    {
        $response = new JsonResponse(null);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);
        $response->setData($this->mix->mix());

        return $response;
    }
}
