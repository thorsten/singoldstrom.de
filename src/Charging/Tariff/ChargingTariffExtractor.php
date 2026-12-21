<?php

declare(strict_types=1);

namespace App\Charging\Tariff;

use App\Charging\Live\OcpiValues;
use RuntimeException;

/**
 * Ad hoc tariffs of the live charge points around the town from the OCPDB of MobiData BW. Runs only in GitHub
 * Actions: the tariff associations have no filter (17 pages on 21.12.2026) and the API throttles with HTTP 429, so
 * the run takes minutes. A tariff is linked to the "uid" of an EVSE, which only the locations carry.
 */
final readonly class ChargingTariffExtractor
{
    private const int PAGE_SIZE = 100;

    public function __construct(
        private OcpdbReader $reader,
        private LiveEvseDirectory $directory,
    ) {}

    /**
     * @return array{tariffs: list<TariffRecord>, livePoints: int, pages: int} pages: pages of tariff associations
     *
     * @throws RuntimeException on an answer that is not usable, or when the API keeps throttling
     */
    public function extract(): array
    {
        $evseIds = $this->directory->evseIdsByUid();
        if ([] === $evseIds) {
            return ['tariffs' => [], 'livePoints' => 0, 'pages' => 0];
        }

        // uid => tariff id and time of the newest ad hoc association
        $chosen = [];
        $pages = 0;
        foreach ($this->reader->pages('/api/ocpi/3.0/tariff-associations?limit=' . self::PAGE_SIZE) as $page) {
            $pages++;
            foreach (OcpiValues::maps($page['items'] ?? null) as $association) {
                $chosen = self::choose($chosen, $association, $evseIds);
            }
        }

        $prices = [];
        $tariffs = [];
        foreach ($chosen as $uid => $choice) {
            $id = $choice['tariff'];
            if (!array_key_exists($id, $prices)) {
                $prices[$id] = OcpiTariffParser::parse($this->reader->get(
                    '/api/ocpi/3.0/tariffs/' . rawurlencode($id),
                ));
            }
            $price = $prices[$id];
            $evseId = $evseIds[$uid] ?? null;
            if (null === $price || null === $evseId) {
                continue;
            }
            $tariffs[] = new TariffRecord(
                $evseId,
                $price['energyPrice'],
                $price['vatPercent'],
                $price['taxIncluded'],
                $price['timeFee'],
                $price['updatedAt'],
            );
        }

        return ['tariffs' => $tariffs, 'livePoints' => count($evseIds), 'pages' => $pages];
    }

    /**
     * @param array<string, array{tariff: string, updated: int}> $chosen
     * @param array<array-key, mixed> $association
     * @param array<string, string> $evseIds
     *
     * @return array<string, array{tariff: string, updated: int}> with the association applied to our points
     */
    private static function choose(array $chosen, array $association, array $evseIds): array
    {
        $tariffId = OcpiValues::text($association['tariff_id'] ?? null);
        if ('AD_HOC_PAYMENT' !== ($association['audience'] ?? null) || '' === $tariffId) {
            return $chosen;
        }
        $updated = OcpiValues::time($association['last_updated'] ?? null)?->getTimestamp() ?? 0;
        foreach (OcpiValues::maps($association['evses'] ?? null) as $evse) {
            $uid = 'u' . OcpiValues::text($evse['evse_uid'] ?? null);
            if (!array_key_exists($uid, $evseIds) || ($chosen[$uid]['updated'] ?? -1) >= $updated) {
                continue;
            }
            $chosen[$uid] = ['tariff' => $tariffId, 'updated' => $updated];
        }

        return $chosen;
    }
}
