<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Grid\PowerMixProvider;
use App\Grid\PriceHistoryProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Electricity grid (page /netz): price history, German power mix and grid frequency.
 */
final readonly class GridController
{
    public function __construct(
        private PriceHistoryProvider $prices,
        private PowerMixProvider $mix,
    ) {}

    #[Route('/api/grid/prices', name: 'api_grid_prices', methods: ['GET'])]
    #[Cache(maxage: 900, public: true)]
    public function prices(): JsonResponse
    {
        return self::json($this->prices->history());
    }

    #[Route('/api/grid/mix', name: 'api_grid_mix', methods: ['GET'])]
    #[Cache(maxage: 900, public: true)]
    public function mix(): JsonResponse
    {
        return self::json($this->mix->mix());
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data): JsonResponse
    {
        $response = new JsonResponse(null);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($data);
    }
}
