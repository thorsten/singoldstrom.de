<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Grid\ForecastProvider;
use App\Grid\FrequencyProvider;
use App\Grid\FrequencyUnavailableException;
use App\Grid\PowerMixProvider;
use App\Grid\PriceHistoryProvider;
use App\Grid\SolarShareProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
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
        private FrequencyProvider $frequency,
        private SolarShareProvider $solarShare,
        private ForecastProvider $forecast,
    ) {}

    #[Route('/api/grid/prices', name: 'api_grid_prices', methods: ['GET'])]
    #[Cache(maxage: 900, public: true)]
    public function prices(): JsonResponse
    {
        return self::json($this->prices->history());
    }

    /**
     * An answer without data is cached for a minute only, so the card fills soon after the next cron run.
     */
    #[Route('/api/grid/mix', name: 'api_grid_mix', methods: ['GET'])]
    public function mix(): JsonResponse
    {
        $mix = $this->mix->mix();
        $response = self::json($mix);
        $response->setPublic();
        $response->setMaxAge(null === $mix['timestamp'] ? 60 : 900);

        return $response;
    }

    /**
     * Germany's solar and load forecast for the day curve. Empty until the cron has fetched it.
     */
    #[Route('/api/grid/forecast', name: 'api_grid_forecast', methods: ['GET'])]
    public function forecast(): JsonResponse
    {
        $forecast = $this->forecast->today();
        $response = self::json($forecast);
        $response->setPublic();
        $response->setMaxAge([] === $forecast['points'] ? 60 : 900);

        return $response;
    }

    /**
     * Like the power mix it rests on: an answer without data is cached for a minute only.
     */
    #[Route('/api/solar-share', name: 'api_solar_share', methods: ['GET'])]
    public function solarShare(): JsonResponse
    {
        $share = $this->solarShare->share();
        $response = self::json($share);
        $response->setPublic();
        $response->setMaxAge(null === $share['timestamp'] ? 60 : 300);

        return $response;
    }

    /**
     * Not cached as a whole: the provider keeps the reading for 30 seconds and the 503 must not stick.
     */
    #[Route('/api/grid/frequency', name: 'api_grid_frequency', methods: ['GET'])]
    public function frequency(): JsonResponse
    {
        try {
            $response = self::json($this->frequency->frequency());
        } catch (FrequencyUnavailableException) {
            $response = new JsonResponse(['error' => 'frequency unavailable'], Response::HTTP_SERVICE_UNAVAILABLE);
            $response->headers->set('Cache-Control', 'no-store');

            return $response;
        }
        $response->setPublic();
        $response->setMaxAge(30);

        return $response;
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
