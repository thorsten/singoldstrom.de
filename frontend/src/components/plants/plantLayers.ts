import type { PlantFeature, PlantKind } from '../../api/types';
import type { ThemeColors } from '../../hooks/useThemeColors';

export type Layer = PlantKind | 'charging';

/** `param`: Name der Ebene in `?ebenen=` auf /karte */
export const LAYERS: { key: Layer; param: string; label: string }[] = [
  { key: 'pv-roof', param: 'dach', label: 'PV-Dach (Gewerbe und Stadt)' },
  { key: 'pv-ground', param: 'freiflaeche', label: 'PV-Freifläche' },
  { key: 'hydro', param: 'wasserkraft', label: 'Wasserkraft' },
  { key: 'biomass', param: 'biomasse', label: 'Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas)' },
  { key: 'thermal', param: 'erdgas', label: 'Kraft-Wärme-Kopplung (Erdgas)' },
  { key: 'wind', param: 'wind', label: 'Windkraft' },
  { key: 'storage', param: 'speicher', label: 'Batteriespeicher' },
  { key: 'charging', param: 'ladesaeulen', label: 'Ladesäulen' },
];

export const KIND_LABELS: Record<PlantKind, string> = {
  'pv-roof': 'PV-Dach',
  'pv-ground': 'PV-Freifläche',
  hydro: 'Wasserkraft',
  storage: 'Batteriespeicher',
  biomass: 'Kraft-Wärme-Kopplung (erneuerbar)',
  thermal: 'Kraft-Wärme-Kopplung (Erdgas)',
  wind: 'Windkraft',
};

/**
 * Farben aus DESIGN.md: Dach Königsblau, Freifläche Hellgrün, Wasser Petrol, Speicher Blau, Ladesäulen gedämpft;
 * Kraft-Wärme-Kopplung erneuerbar Pink, fossil Orange, Wind Violett. Acht Ebenen sind mehr, als Farbe allein trägt: Liste, Popup
 * und Ebenenschalter nennen die Art immer mit
 */
export function layerColor(layer: Layer, colors: ThemeColors): string {
  const map: Record<Layer, string> = {
    'pv-roof': colors.bar,
    'pv-ground': colors.sun,
    hydro: colors.teal,
    storage: colors.normal,
    biomass: colors.mapBiomass,
    thermal: colors.mapThermal,
    wind: colors.mapWind,
    charging: colors.muted,
  };
  return map[layer];
}

/** Kreisfläche wächst mit der Leistung (Speicher: Kapazität), Radius zwischen 6 und 26 px */
export function plantRadius(plant: PlantFeature): number {
  const value = plant.properties.kind === 'storage' ? (plant.properties.kwh ?? plant.properties.kw) : plant.properties.kw;
  return Math.min(26, Math.max(6, 4 + Math.sqrt(Math.max(0, value)) * 0.6));
}

type Located = { geometry: { coordinates: [number, number] } };

/** Südwest- und Nordost-Ecke aller Punkte ([lat, lon]), damit Wasserkraft und Speicher am Stadtrand im Bild sind */
export function plantBounds(plants: Located[], stations: Located[]): [[number, number], [number, number]] | null {
  const points = [...plants, ...stations].map((item) => item.geometry.coordinates);
  if (points.length === 0) {
    return null;
  }
  const lats = points.map(([, lat]) => lat);
  const lons = points.map(([lon]) => lon);
  return [
    [Math.min(...lats), Math.min(...lons)],
    [Math.max(...lats), Math.max(...lons)],
  ];
}
