<?php

declare(strict_types=1);

namespace App\Mastr;

use App\Enum\EnergyCarrier;
use App\Enum\Orientation;
use App\Enum\PvLocation;
use App\Enum\PvUsage;
use App\Enum\TiltClass;
use App\Enum\UnitStatus;

/**
 * Maps MaStR catalogue values (German labels from Katalogwerte.xml) to our enums.
 * Labels are normalised (lower case, no spaces/hyphens, umlauts spelled out), so small
 * changes in spelling between exports do not break the mapping.
 */
final class CatalogMapper
{
    /** Fallback when the export has no Katalogwerte.xml: well-known ids of the Betriebsstatus catalogue */
    private const array STATUS_IDS = [
        '31' => UnitStatus::Planned,
        '35' => UnitStatus::Operating,
        '37' => UnitStatus::TemporarilyDecommissioned,
        '38' => UnitStatus::Decommissioned,
    ];

    private const array ORIENTATIONS = [
        'nord' => Orientation::North,
        'nordost' => Orientation::NorthEast,
        'ost' => Orientation::East,
        'suedost' => Orientation::SouthEast,
        'sued' => Orientation::South,
        'suedwest' => Orientation::SouthWest,
        'west' => Orientation::West,
        'nordwest' => Orientation::NorthWest,
        'ostwest' => Orientation::EastWest,
        'nachgefuehrt' => Orientation::Tracked,
    ];

    /**
     * @param array<string, string> $catalog id => label
     */
    public function __construct(
        private array $catalog = [],
    ) {}

    /**
     * @param array<string, string> $catalog
     */
    public function withCatalog(array $catalog): self
    {
        return new self($catalog);
    }

    public function status(?string $value): UnitStatus
    {
        if (null === $value) {
            return UnitStatus::Operating;
        }
        $label = $this->normalize($this->label($value));

        return match (true) {
            str_contains($label, 'inplanung') => UnitStatus::Planned,
            str_contains($label, 'vorueber') => UnitStatus::TemporarilyDecommissioned,
            str_contains($label, 'endgueltig'), str_contains($label, 'stillgelegt') => UnitStatus::Decommissioned,
            str_contains($label, 'inbetrieb') => UnitStatus::Operating,
            default => self::STATUS_IDS[$value] ?? UnitStatus::Operating,
        };
    }

    public function location(?string $value): PvLocation
    {
        if (null === $value) {
            return PvLocation::Other;
        }
        $label = $this->normalize($this->label($value));

        return match (true) {
            str_contains($label, 'steckerfertig'), str_contains($label, 'balkon') => PvLocation::Balcony,
            str_contains($label, 'freiflaeche') => PvLocation::Ground,
            // ArtDerSolaranlage: „Gebäudesolaranlage“; ältere Exporte: Lage „Bauliche Anlagen (Hausdach, Gebäude …)“
            str_contains($label, 'hausdach'), str_contains($label, 'gebaeude') => PvLocation::Building,
            default => PvLocation::Other,
        };
    }

    public function orientation(?string $value): Orientation
    {
        if (null === $value) {
            return Orientation::Unknown;
        }
        $label = $this->normalize($this->label($value));
        if (str_starts_with($label, 'nachgef') || str_contains($label, 'nachfuehr')) {
            return Orientation::Tracked;
        }

        return self::ORIENTATIONS[$label] ?? Orientation::Unknown;
    }

    public function tilt(?string $value): TiltClass
    {
        if (null === $value) {
            return TiltClass::Unknown;
        }
        $label = $this->normalize($this->label($value));

        return match (true) {
            str_contains($label, 'horizontal'), str_starts_with($label, 'unter5') => TiltClass::Horizontal,
            str_starts_with($label, '5-20') => TiltClass::From5To20,
            str_starts_with($label, '21-40') => TiltClass::From21To40,
            str_starts_with($label, '41-60') => TiltClass::From41To60,
            str_starts_with($label, '61-89') => TiltClass::From61To89,
            str_contains($label, 'vertikal'), str_starts_with($label, '90') => TiltClass::Vertical,
            str_contains($label, 'nachgef') => TiltClass::Tracked,
            default => TiltClass::Unknown,
        };
    }

    public function usage(?string $value): PvUsage
    {
        if (null === $value) {
            return PvUsage::Unknown;
        }
        $label = $this->normalize($this->label($value));

        return match (true) {
            str_contains($label, 'haushalt') => PvUsage::Household,
            str_contains($label, 'gewerbe') => PvUsage::Commercial,
            str_contains($label, 'industrie') => PvUsage::Industry,
            str_contains($label, 'landwirtschaft') => PvUsage::Agriculture,
            str_contains($label, 'oeffentlich') => PvUsage::Public,
            default => PvUsage::Other,
        };
    }

    public function carrier(?string $value): EnergyCarrier
    {
        return null === $value
            ? EnergyCarrier::Other
            : EnergyCarrier::fromCatalog($this->normalize($this->label($value)), $value);
    }

    public function label(string $value): string
    {
        return $this->catalog[$value] ?? $value;
    }

    private function normalize(string $label): string
    {
        $label = mb_strtolower(trim($label));
        $label = strtr($label, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', ' ' => '', '–' => '-']);
        // Keep the hyphen in tilt ranges ("21-40"), drop it elsewhere ("süd-west")
        if (1 !== preg_match('/^\d/', $label)) {
            $label = str_replace('-', '', $label);
        }

        return $label;
    }
}
