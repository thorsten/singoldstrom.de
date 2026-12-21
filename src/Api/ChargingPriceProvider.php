<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\ChargePointTariff;
use App\Repository\ChargePointTariffRepository;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Ad hoc prices of the charge points (MobiData BW), as delivered inside /api/charging-stations */
final readonly class ChargingPriceProvider
{
    public function __construct(
        private ChargePointTariffRepository $tariffs,
        private LocalTime $time,
        #[Autowire('%app.charging.tariff_max_age_months%')]
        private int $tariffMaxAgeMonths,
    ) {}

    /**
     * Ad hoc prices by EVSE id. A tariff the operator has not touched for app.charging.tariff_max_age_months is
     * left out: nobody can tell whether it still holds.
     *
     * @return array<string, array{energy: float, vatPercent: ?float, taxIncluded: bool, timeFee: bool, updatedAt: string}>
     */
    public function pricesByEvseId(): array
    {
        $oldest = $this->time
            ->now()
            ->setTimezone(new DateTimeZone('UTC'))
            ->modify(sprintf('-%d months', $this->tariffMaxAgeMonths))
            ->format('Y-m-d H:i:s');
        $prices = [];
        foreach ($this->tariffs->findAllIndexedByEvseId() as $evseId => $tariff) {
            if ($tariff->updatedAt->format('Y-m-d H:i:s') < $oldest) {
                continue;
            }
            $prices[$evseId] = $this->price($tariff);
        }

        return $prices;
    }

    /**
     * @return array{energy: float, vatPercent: ?float, taxIncluded: bool, timeFee: bool, updatedAt: string}
     */
    private function price(ChargePointTariff $tariff): array
    {
        return [
            'energy' => $tariff->energyPrice,
            'vatPercent' => $tariff->vatPercent,
            'taxIncluded' => $tariff->taxIncluded,
            'timeFee' => $tariff->timeFee,
            // Stored as UTC wall time; the date shown is the local one
            'updatedAt' => new DateTimeImmutable($tariff->updatedAt->format('Y-m-d H:i:s'), new DateTimeZone('UTC'))
                ->setTimezone($this->time->zone)
                ->format('Y-m-d'),
        ];
    }
}
