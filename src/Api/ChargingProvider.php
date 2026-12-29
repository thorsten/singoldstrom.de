<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\ChargePointLive;
use App\Entity\ChargingStation;
use App\Enum\ChargePointStatus;
use App\Enum\ChargingType;
use App\Enum\ImportType;
use App\Repository\ChargePointLiveRepository;
use App\Repository\ChargingStationRepository;
use App\Repository\ImportRunRepository;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Charging stations as GeoJSON and key figures for the summary.
 */
final readonly class ChargingProvider
{
    public function __construct(
        private ChargingStationRepository $stations,
        private ChargePointLiveRepository $livePoints,
        private ChargingPriceProvider $priceProvider,
        private ImportRunRepository $importRuns,
        private LocalTime $time,
        #[Autowire('%app.charging.live_stale_hours%')]
        private int $staleHours,
        #[Autowire('%app.charging.live_fast_kw%')]
        private float $fastKw,
    ) {}

    /**
     * Register stations with their live status, plus live charge points without a register station. Those are
     * grouped by OCPDB location, without house number and with the position rounded to about 100 m: the operator can
     * be a sharing platform behind which a private wallbox stands.
     *
     * The totals count every charge point once, so that consumers do not have to add up the features themselves.
     *
     * @return array{type: 'FeatureCollection', features: list<array<string, mixed>>, totals: array{chargePoints: int, available: int, occupied: int, outOfService: int, unknown: int, withoutLive: int}, liveSource: array{name: string, fetchedAt: ?string}}
     */
    public function featureCollection(): array
    {
        $staleBefore = $this->time
            ->now()
            ->setTimezone(new DateTimeZone('UTC'))
            ->modify(sprintf('-%d hours', $this->staleHours));
        $prices = $this->priceProvider->pricesByEvseId();
        $byStation = [];
        $byLocation = [];
        foreach ($this->livePoints->findAllOrdered() as $point) {
            if (null === $point->stationExternalId) {
                // Prefixed: a numeric location id would otherwise become an int key
                $byLocation['live-' . $point->locationId][] = $point;
                continue;
            }
            $byStation[$point->stationExternalId][] = $point;
        }
        $totals = ChargingTotals::NONE;
        $features = [];
        foreach ($this->stations->findAllOrdered() as $station) {
            $live = $this->live($byStation[$station->externalId] ?? [], $staleBefore, $prices);
            $totals = ChargingTotals::add($totals, $station->chargePointCount, $live);
            $features[] = [
                'type' => 'Feature',
                'id' => $station->externalId,
                'geometry' => ['type' => 'Point', 'coordinates' => [$station->longitude, $station->latitude]],
                'properties' => [
                    'operator' => $station->operator,
                    'street' => $station->street,
                    'postalCode' => $station->postalCode,
                    'city' => $station->city,
                    'powerKw' => $station->totalPowerKw,
                    'chargePoints' => $station->chargePointCount,
                    'connectors' => $station->connectorTypes,
                    'type' => $station->type->value,
                    'commissionedAt' => $station->commissionedAt?->format('Y-m-d'),
                    'origin' => 'register',
                    'live' => $live,
                ],
            ];
        }
        ksort($byLocation);
        foreach ($byLocation as $id => $points) {
            $live = $this->live($points, $staleBefore);
            $totals = ChargingTotals::add($totals, count($points), $live);
            $features[] = $this->liveOnly($id, $points, $live);
        }
        $run = $this->importRuns->findLatestSuccessful(ImportType::ChargingLive);

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
            'totals' => $totals,
            'liveSource' => [
                'name' => 'MobiData BW',
                'fetchedAt' => null === $run ? null : $this->time->format($run->finishedAt ?? $run->startedAt),
            ],
        ];
    }

    /**
     * @param list<ChargePointLive> $points
     * @param array<string, array{energy: float, vatPercent: ?float, taxIncluded: bool, timeFee: bool, updatedAt: string}> $prices
     *     by EVSE id; empty for locations known only from the live data
     *
     * @return ?array{available: int, occupied: int, outOfService: int, unknown: int, points: list<array{status: string, since: ?string, powerKw: ?float, price: ?array{energy: float, vatPercent: ?float, taxIncluded: bool, timeFee: bool, updatedAt: string}}>, fetchedAt: string}
     */
    private function live(array $points, DateTimeImmutable $staleBefore, array $prices = []): ?array
    {
        if ([] === $points) {
            return null;
        }
        $list = [];
        $oldest = $points[0]->fetchedAt;
        foreach ($points as $point) {
            $status = $point->fetchedAt < $staleBefore ? ChargePointStatus::Unknown : $point->status;
            $list[] = [
                'status' => $status->key(),
                'since' =>
                    ChargePointStatus::Unknown === $status || null === $point->statusSince
                        ? null
                        : $this->time->format($point->statusSince),
                'powerKw' => $point->maxPowerKw,
                'price' => $prices[$point->evseId] ?? null,
            ];
            $oldest = min($oldest, $point->fetchedAt);
        }

        $tally = array_count_values(array_column($list, 'status'));

        return [
            'available' => $tally['available'] ?? 0,
            'occupied' => $tally['occupied'] ?? 0,
            'outOfService' => $tally['outOfService'] ?? 0,
            'unknown' => $tally['unknown'] ?? 0,
            'points' => $list,
            'fetchedAt' => $this->time->format($oldest),
        ];
    }

    /**
     * @param non-empty-list<ChargePointLive> $points
     * @param ?array<string, mixed> $live
     *
     * @return array<string, mixed>
     */
    private function liveOnly(string $id, array $points, ?array $live): array
    {
        $count = count($points);
        $latitude = array_sum(array_map(static fn(ChargePointLive $p): float => $p->latitude, $points)) / $count;
        $longitude = array_sum(array_map(static fn(ChargePointLive $p): float => $p->longitude, $points)) / $count;
        $power = max(array_map(static fn(ChargePointLive $p): float => $p->maxPowerKw ?? 0.0, $points));

        return [
            'type' => 'Feature',
            'id' => $id,
            'geometry' => ['type' => 'Point', 'coordinates' => [round($longitude, 3), round($latitude, 3)]],
            'properties' => [
                'operator' => self::publicOperator($points[0]->operator),
                'street' => self::withoutHouseNumber($points[0]->street),
                'postalCode' => '',
                'city' => '',
                'powerKw' => $power,
                'chargePoints' => $count,
                'connectors' => [],
                'type' => ($power > $this->fastKw ? ChargingType::Fast : ChargingType::Normal)->value,
                'commissionedAt' => null,
                'origin' => 'live',
                'live' => $live,
            ],
        ];
    }

    /**
     * Behind a sharing platform a private person can operate the wallbox, and the OCPDB sometimes delivers only an
     * operator id ("DE*EWE"). Only names with a legal form of a company are shown.
     */
    private static function publicOperator(string $operator): string
    {
        $company = 1 === preg_match(
            '/(?:^|\s)(?:GmbH|AG|SE|KG|KGaA|OHG|eG|e\.K\.|e\.V\.|UG|mbH|Ltd\.?|S\.A\.|B\.V\.|N\.V\.|S\.p\.A\.|Oy|AB|AS)(?:\s|$|,|\))/u',
            $operator,
        );

        return $company ? $operator : 'Betreiber laut MobiData BW';
    }

    /**
     * "Lindenweg 7a", "12 Lindenweg", "Lindenweg 7, Tiefgarage" → "Lindenweg"; only a number → "". Everything from
     * the house number on goes: behind a location known only from the live data can be a private wallbox. A number
     * that belongs to the name ("Straße des 17. Juni") stays.
     */
    private static function withoutHouseNumber(string $street): string
    {
        $number = '\d+\s?[a-zA-Z]?(?:\s?[-\/]\s?\d+\s?[a-zA-Z]?)?';
        $street = (string) preg_replace('/^\s*' . $number . '[\s,]+(?=\p{L})/u', '', $street);

        return trim((string) preg_replace('/(?:[\s,]+|(?<=\p{L})|^)\d+(?!\d*\.\s?\p{L}).*$/u', '', $street), " ,\t");
    }

    /**
     * @return array{stationCount: int, chargePointCount: int, fastChargePointCount: int, totalPowerKw: float, addedChargePointsThisYear: int}
     */
    public function summary(int $year): array
    {
        $stations = $this->stations->findAll();
        $points = static fn(array $list): int => array_sum(array_map(
            static fn(ChargingStation $s): int => $s->chargePointCount,
            $list,
        ));

        return [
            'stationCount' => count($stations),
            'chargePointCount' => $points($stations),
            'fastChargePointCount' => $points(array_filter(
                $stations,
                static fn(ChargingStation $s): bool => ChargingType::Fast === $s->type,
            )),
            'totalPowerKw' => round(
                array_sum(array_map(static fn(ChargingStation $s): float => $s->totalPowerKw, $stations)),
                1,
            ),
            'addedChargePointsThisYear' => $points(array_filter(
                $stations,
                static fn(ChargingStation $s): bool => (int) $s->commissionedAt?->format('Y') === $year,
            )),
        ];
    }

    /**
     * Charging power and charge points per commissioning year (stations without date are skipped).
     *
     * @return array<int, array{kw: float, points: int}>
     */
    public function byYear(): array
    {
        $years = [];
        foreach ($this->stations->findAll() as $station) {
            if (null === $station->commissionedAt) {
                continue;
            }
            $year = (int) $station->commissionedAt->format('Y');
            $years[$year] ??= ['kw' => 0.0, 'points' => 0];
            $years[$year]['kw'] += $station->totalPowerKw;
            $years[$year]['points'] += $station->chargePointCount;
        }

        return $years;
    }
}
