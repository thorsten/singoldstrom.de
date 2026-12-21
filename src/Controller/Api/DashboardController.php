<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\BalconyProvider;
use App\Api\BuildoutProvider;
use App\Api\ChangesProvider;
use App\Api\ChargingProvider;
use App\Api\ChargingUsageProvider;
use App\Api\Co2Factor;
use App\Api\EquivalentsMeta;
use App\Api\EvShareProvider;
use App\Api\GenerationProvider;
use App\Api\LocalTime;
use App\Api\MetaProvider;
use App\Api\MunicipalProvider;
use App\Api\ScenarioAssumptions;
use App\Api\ScenarioProvider;
use App\Api\SegmentProvider;
use App\Api\SummaryProvider;
use App\Energy\CarrierClassifier;
use App\Grid\BestTimesProvider;
use App\Market\MarketProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public, read-only JSON API of the dashboard.
 */
final readonly class DashboardController
{
    public function __construct(
        private SummaryProvider $summary,
        private GenerationProvider $generation,
        private BuildoutProvider $buildout,
        private SegmentProvider $segments,
        private MetaProvider $meta,
        private ChargingProvider $charging,
        private ChargingUsageProvider $chargingUsage,
        private LocalTime $time,
        private BestTimesProvider $bestTimes,
        private MarketProvider $market,
        private ChangesProvider $changes,
        private EquivalentsMeta $equivalents,
        private MunicipalProvider $municipal,
        private ScenarioProvider $scenario,
        private EvShareProvider $evShare,
        private ScenarioAssumptions $scenarioAssumptions,
        private Co2Factor $co2,
        private BalconyProvider $balcony,
        private CarrierClassifier $carriers,
    ) {}

    /**
     * Floats stay floats (0.0 instead of 0), so clients get stable types.
     */
    private static function json(mixed $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse(null, $status);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($data);
    }

    #[Route('/api/summary', name: 'api_summary', methods: ['GET'])]
    #[Cache(maxage: 300, public: true)]
    public function summary(): JsonResponse
    {
        return self::json($this->summary->summary());
    }

    #[Route('/api/generation', name: 'api_generation', methods: ['GET'])]
    #[Cache(maxage: 300, public: true)]
    public function generation(Request $request): JsonResponse
    {
        $date = $request->query->getString('date');
        $day = '' === $date ? $this->time->today() : $this->time->parseDate($date);
        if (null === $day) {
            return self::json(['error' => 'Parameter "date" must be YYYY-MM-DD.'], 400);
        }

        return self::json($this->generation->day($day));
    }

    #[Route('/api/buildout', name: 'api_buildout', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function buildout(): JsonResponse
    {
        return self::json(['years' => $this->buildout->years(), 'latestChanges' => $this->changes->latest()]);
    }

    #[Route('/api/segments', name: 'api_segments', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function segments(): JsonResponse
    {
        return self::json($this->segments->segments());
    }

    #[Route('/api/balcony', name: 'api_balcony', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function balcony(): JsonResponse
    {
        return self::json($this->balcony->balcony());
    }

    #[Route('/api/charging-stations', name: 'api_charging_stations', methods: ['GET'])]
    #[Cache(maxage: 300, public: true)]
    public function chargingStations(): JsonResponse
    {
        $response = self::json($this->charging->featureCollection());
        $response->headers->set('Content-Type', 'application/geo+json');

        return $response;
    }

    #[Route('/api/charging-usage', name: 'api_charging_usage', methods: ['GET'])]
    #[Cache(maxage: 300, public: true)]
    public function chargingUsage(): JsonResponse
    {
        return self::json($this->chargingUsage->usage());
    }

    #[Route('/api/meta', name: 'api_meta', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function meta(): JsonResponse
    {
        $meta = $this->meta->meta();
        $assumptions = is_array($meta['assumptions'] ?? null) ? $meta['assumptions'] : [];

        return self::json([
            ...$meta,
            'assumptions' => [
                ...$assumptions,
                'scenario' => $this->scenarioAssumptions->assumptions(),
                // Energy carriers that count as renewable or fossil (app.energy.*); anything else is unknown
                'energyCarriers' => $this->carriers->labels(),
            ],
            'equivalents' => $this->equivalents->equivalents(),
            'co2' => $this->co2->meta(),
        ]);
    }

    #[Route('/api/best-times', name: 'api_best_times', methods: ['GET'])]
    #[Cache(maxage: 300, public: true)]
    public function bestTimes(): JsonResponse
    {
        return self::json($this->bestTimes->bestTimes());
    }

    #[Route('/api/market', name: 'api_market', methods: ['GET'])]
    #[Cache(maxage: 300, public: true)]
    public function market(): JsonResponse
    {
        return self::json($this->market->market());
    }

    #[Route('/api/municipal', name: 'api_municipal', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function municipal(): JsonResponse
    {
        return self::json($this->municipal->municipal());
    }

    /**
     * Without a reference year there is nothing to simulate; the 503 must not be cached publicly.
     */
    #[Route('/api/scenario', name: 'api_scenario', methods: ['GET'])]
    public function scenario(): JsonResponse
    {
        $data = $this->scenario->scenario();
        if (null === $data) {
            $response = self::json(['error' => 'Reference year missing. Run app:scenario:build-reference.'], 503);
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');

            return $response;
        }

        $response = self::json($data);
        $response->setPublic();
        $response->setMaxAge(86_400);

        return $response;
    }

    #[Route('/api/ev-share', name: 'api_ev_share', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function evShare(): JsonResponse
    {
        return self::json($this->evShare->evShare());
    }
}
