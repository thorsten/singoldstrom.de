<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Estimation\OrientationMapper;
use App\Hydro\HydroConfig;
use App\Repository\ImportRunRepository;
use App\Repository\PvUnitRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sources, licences, data status and the assumptions of the estimate (shown on /methodik).
 */
final readonly class MetaProvider
{
    public function __construct(
        private ImportRunRepository $importRuns,
        private PvUnitRepository $pvUnits,
        private OrientationMapper $mapper,
        private LocalTime $time,
        private ConsumptionMeta $consumption,
        private HydroConfig $hydro,
        #[Autowire('%app.estimation.performance_ratio%')]
        private float $performanceRatio,
        #[Autowire('%app.estimation.fallback_azimuth%')]
        private int $fallbackAzimuth,
        #[Autowire('%app.estimation.fallback_tilt%')]
        private int $fallbackTilt,
        #[Autowire('%app.estimation.tracked_tilt%')]
        private int $trackedTilt,
        #[Autowire('%app.estimation.tracked_factor%')]
        private float $trackedFactor,
        #[Autowire('%app.estimation.green_threshold%')]
        private float $greenThreshold,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
        #[Autowire('%app.best_times.weight_renewable%')]
        private float $bestTimesWeightRenewable,
        #[Autowire('%app.best_times.weight_price%')]
        private float $bestTimesWeightPrice,
        #[Autowire('%app.best_times.weight_pv%')]
        private float $bestTimesWeightPv,
        #[Autowire('%app.best_times.window_hours%')]
        private int $bestTimesWindowHours,
        #[Autowire('%app.market.min_priced_share%')]
        private float $marketMinPricedShare,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        $operating = $this->pvUnits->findOperating();
        $total = 0.0;
        $fallback = 0.0;
        foreach ($operating as $unit) {
            $total += $unit->grossKwp;
            if ($this->mapper->isFallback($unit->orientation, $unit->tilt)) {
                $fallback += $unit->grossKwp;
            }
        }

        return [
            'sources' => [
                [
                    'key' => 'mastr',
                    'name' => 'Marktstammdatenregister',
                    'publisher' => 'Bundesnetzagentur',
                    'url' => 'https://www.marktstammdatenregister.de',
                    'license' => 'Datenlizenz Deutschland – Namensnennung – Version 2.0',
                ],
                [
                    'key' => 'charging',
                    'name' => 'Ladesäulenregister',
                    'publisher' => 'Bundesnetzagentur',
                    'url' => 'https://www.bundesnetzagentur.de/ladesaeulenregister',
                    'license' => 'CC BY 4.0',
                ],
                [
                    'key' => 'open-meteo',
                    'name' => 'Open-Meteo',
                    'publisher' => 'Open-Meteo.com',
                    'url' => 'https://open-meteo.com',
                    'license' => 'CC BY 4.0',
                ],
                [
                    'key' => 'satellite',
                    'name' => 'Satellitendaten EUMETSAT LSA SAF',
                    'publisher' => 'EUMETSAT, über Open-Meteo.com',
                    'url' => 'https://lsa-saf.eumetsat.int',
                    'license' => 'CC BY 4.0 (Open-Meteo)',
                ],
                [
                    'key' => 'energy-charts',
                    'name' => 'Börsenstrompreise und Erneuerbaren-Anteil',
                    'publisher' => 'Bundesnetzagentur | SMARD.de und Fraunhofer ISE, über Energy-Charts',
                    'url' => 'https://www.energy-charts.info',
                    'license' => 'CC BY 4.0',
                ],
                [
                    'key' => 'energy-charts-grid',
                    'name' => 'Netzfrequenz und Strommix Deutschland',
                    'publisher' => 'Fraunhofer ISE, über Energy-Charts',
                    'url' => 'https://www.energy-charts.info',
                    'license' => 'CC BY 4.0',
                ],
                [
                    'key' => 'kba',
                    'name' => 'Pkw mit Elektroantrieb (Gemeinden)',
                    'publisher' => 'Kraftfahrt-Bundesamt',
                    'url' => 'https://www.kba.de',
                    'license' => 'Datenlizenz Deutschland – Namensnennung – Version 2.0',
                ],
                [
                    'key' => 'gkd',
                    'name' => 'Abfluss an Wertach und Singold (Pegel Türkheim und Langerringen), Gewässerkundlicher Dienst Bayern',
                    'publisher' => 'Bayerisches Landesamt für Umwelt, www.lfu.bayern.de',
                    'url' => 'https://www.gkd.bayern.de',
                    'license' => $this->hydro->license,
                ],
                ...$this->consumption->sources(),
            ],
            'imports' => [
                'mastr' => $this->run(ImportType::Mastr),
                'charging' => $this->run(ImportType::Charging),
                'irradiance' => $this->run(ImportType::Irradiance),
                'evShare' => $this->run(ImportType::EvShare),
            ],
            'assumptions' => [
                'performanceRatio' => $this->performanceRatio,
                'fallbackAzimuth' => $this->fallbackAzimuth,
                'fallbackTilt' => $this->fallbackTilt,
                'trackedTilt' => $this->trackedTilt,
                'trackedFactor' => $this->trackedFactor,
                'greenThreshold' => $this->greenThreshold,
                'fallbackShare' => $total > 0 ? round($fallback / $total, 4) : 0.0,
                'location' => ['latitude' => $this->latitude, 'longitude' => $this->longitude],
                'consumption' => $this->consumption->assumptions(),
                'hydro' => $this->hydro->assumptions(),
                'bestTimes' => [
                    'weightRenewable' => $this->bestTimesWeightRenewable,
                    'weightPrice' => $this->bestTimesWeightPrice,
                    'weightPv' => $this->bestTimesWeightPv,
                    'windowHours' => $this->bestTimesWindowHours,
                ],
                'market' => [
                    'minPricedShare' => $this->marketMinPricedShare,
                ],
            ],
        ];
    }

    /**
     * @return array{lastSuccessAt: ?string, lastRunAt: ?string, lastStatus: ?string}
     */
    private function run(ImportType $type): array
    {
        $latest = $this->importRuns->findLatest($type);
        $success = $this->importRuns->findLatestSuccessful($type);

        return [
            'lastSuccessAt' => $this->date($success),
            'lastRunAt' => $this->date($latest),
            'lastStatus' => $latest?->status->value,
        ];
    }

    private function date(?ImportRun $run): ?string
    {
        if (null === $run) {
            return null;
        }

        return $this->time->format($run->finishedAt ?? $run->startedAt);
    }
}
