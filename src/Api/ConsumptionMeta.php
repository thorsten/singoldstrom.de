<?php

declare(strict_types=1);

namespace App\Api;

use App\Consumption\ConsumptionEstimator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sources and assumptions of the consumption estimate (part of /api/meta).
 */
final readonly class ConsumptionMeta
{
    public function __construct(
        private ConsumptionEstimator $consumption,
        #[Autowire('%app.consumption.households_mwh%')]
        private float $householdsMwh,
        #[Autowire('%app.consumption.commercial_mwh%')]
        private float $commercialMwh,
        #[Autowire('%app.consumption.municipal_mwh%')]
        private float $municipalMwh,
        #[Autowire('%app.consumption.commercial_band_share%')]
        private float $commercialBandShare,
        #[Autowire('%app.consumption.data_year%')]
        private int $dataYear,
        #[Autowire('%app.consumption.report_renewable_share%')]
        private float $reportRenewableShare,
        #[Autowire('%app.consumption.source_title%')]
        private string $sourceTitle,
        #[Autowire('%app.consumption.source_url%')]
        private string $sourceUrl,
    ) {}

    /**
     * @return list<array{key: string, name: string, publisher: string, url: string, license: string}>
     */
    public function sources(): array
    {
        return [
            [
                'key' => 'consumption',
                'name' => 'Stromverbrauch (Datenstand ' . $this->dataYear . ')',
                'publisher' => $this->sourceTitle,
                'url' => $this->sourceUrl,
                'license' => 'Veröffentlichung der Stadt Schwabmünchen',
            ],
            [
                'key' => 'load-profiles',
                'name' => 'Standardlastprofile Strom 2025 (H25, G25)',
                'publisher' => 'BDEW',
                'url' => 'https://www.bdew.de/energie/standardlastprofile-strom/',
                'license' => 'Nutzung freigegeben',
            ],
        ];
    }

    /**
     * @return array<string, float|int>
     */
    public function assumptions(): array
    {
        return [
            'householdsMwh' => $this->householdsMwh,
            'commercialMwh' => $this->commercialMwh,
            'municipalMwh' => $this->municipalMwh,
            'annualMwh' => $this->consumption->annualMwh(),
            'commercialBandShare' => $this->commercialBandShare,
            'dataYear' => $this->dataYear,
            'reportRenewableShare' => $this->reportRenewableShare,
        ];
    }
}
