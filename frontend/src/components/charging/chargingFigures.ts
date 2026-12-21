import type { ChargingStations } from '../../api/types';

export interface ChargingFigures {
  stations: number;
  chargePoints: number;
  fastChargePoints: number;
}

/** Kennzahlen aus dem Ladesäulenregister (Standorte im Umkreis, Ladepunkte, davon Schnelllader) */
export function chargingFigures(stations: ChargingStations): ChargingFigures {
  // Standorte nur aus den Live-Daten zählen nicht: sie stehen nicht im Register
  return stations.features
    .filter((station) => station.properties.origin === 'register')
    .reduce<ChargingFigures>(
    (sum, station) => ({
      stations: sum.stations + 1,
      chargePoints: sum.chargePoints + station.properties.chargePoints,
      fastChargePoints: sum.fastChargePoints + (station.properties.type === 'fast' ? station.properties.chargePoints : 0),
    }),
    { stations: 0, chargePoints: 0, fastChargePoints: 0 },
  );
}
