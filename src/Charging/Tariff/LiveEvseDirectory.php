<?php

declare(strict_types=1);

namespace App\Charging\Tariff;

use App\Charging\Live\OcpiValues;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The live charge points around the town with the "uid" the OCPDB links tariffs to. Same query and same sources as
 * the live status (ChargingLiveClient), read through the throttled reader.
 */
final readonly class LiveEvseDirectory
{
    private const int PAGE_SIZE = 100;

    /**
     * @param list<string> $sources
     */
    public function __construct(
        private OcpdbReader $reader,
        #[Autowire('%app.city.latitude%')]
        private float $latitude,
        #[Autowire('%app.city.longitude%')]
        private float $longitude,
        #[Autowire('%app.charging.radius_km%')]
        private float $radiusKm,
        #[Autowire('%app.charging.live_sources%')]
        private array $sources,
    ) {}

    /**
     * @return array<string, string> EVSE id by "u" + uid (prefixed: numeric uids would become int keys)
     */
    public function evseIdsByUid(): array
    {
        $evseIds = [];
        $query = http_build_query([
            'lat' => $this->latitude,
            'lon' => $this->longitude,
            'radius' => (int) round($this->radiusKm * 1000),
            'limit' => self::PAGE_SIZE,
        ]);
        foreach ($this->reader->pages('/api/public/v1/locations?' . $query) as $page) {
            foreach (OcpiValues::maps($page['items'] ?? null) as $location) {
                if (!in_array(OcpiValues::text($location['source'] ?? null), $this->sources, true)) {
                    continue;
                }
                foreach (OcpiValues::maps($location['evses'] ?? null) as $evse) {
                    $uid = OcpiValues::text($evse['uid'] ?? null);
                    $evseId = OcpiValues::text($evse['evse_id'] ?? null);
                    if ('' === $uid || '' === $evseId) {
                        continue;
                    }
                    $evseIds['u' . $uid] = $evseId;
                }
            }
        }

        return $evseIds;
    }
}
