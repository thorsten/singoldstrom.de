export interface SimulationInput {
  year: number;
  pvPerKwp: number[];
  consumptionKw: number[];
  kwp: number;
  storageKwh: number;
  /** Wirkungsgrad eines vollen Zyklus; je Richtung √η */
  efficiency: number;
  /** Ertrag je kW Windleistung und Stunde (kWh); fehlt die Reihe, gibt es keinen Wind */
  windPerKw?: number[] | null;
  /** Nennleistung der gedachten Windräder in kW */
  windKw?: number;
  /** Wasserkraft als gleichmäßiges Band in kW (erwarteter Jahresertrag ÷ 8.760 h) */
  hydroKw?: number;
}

export interface SimulationResult {
  balanceShare: number;
  coveredShare: number;
  pvMwh: number;
  windMwh: number;
  hydroMwh: number;
  monthlyCovered: number[];
}

const HOUR_MS = 3_600_000;

/**
 * Stundenweise, gierig: Überschuss lädt, Defizit entlädt; kein Netzladen, Start leer, keine Leistungsgrenze.
 * Sonne, Wind und Wasserkraft zählen zusammen als eigene Erzeugung; die Wasserkraft liefert in jeder Stunde gleich viel.
 */
export function simulate({
  year,
  pvPerKwp,
  consumptionKw,
  kwp,
  storageKwh,
  efficiency,
  windPerKw = null,
  windKw = 0,
  hydroKw = 0,
}: SimulationInput): SimulationResult {
  const oneWay = Math.sqrt(efficiency);
  const start = Date.UTC(year, 0, 1);
  const monthLoad = new Array<number>(12).fill(0);
  const monthCovered = new Array<number>(12).fill(0);
  let soc = 0;
  let pvSum = 0;
  let windSum = 0;
  let hydroSum = 0;
  let loadSum = 0;
  let coveredSum = 0;

  consumptionKw.forEach((load, hour) => {
    const pv = (pvPerKwp[hour] ?? 0) * kwp;
    const wind = (windPerKw?.[hour] ?? 0) * windKw;
    const generation = pv + wind + hydroKw;
    const direct = Math.min(generation, load);
    let covered = direct;
    if (generation > load) {
      soc = Math.min(storageKwh, soc + (generation - load) * oneWay);
    } else {
      const fromStorage = Math.min(soc * oneWay, load - generation);
      soc -= fromStorage / oneWay;
      covered += fromStorage;
    }
    const month = new Date(start + hour * HOUR_MS).getUTCMonth();
    monthLoad[month] = (monthLoad[month] ?? 0) + load;
    monthCovered[month] = (monthCovered[month] ?? 0) + covered;
    pvSum += pv;
    windSum += wind;
    hydroSum += hydroKw;
    loadSum += load;
    coveredSum += covered;
  });

  return {
    balanceShare: loadSum > 0 ? (pvSum + windSum + hydroSum) / loadSum : 0,
    coveredShare: loadSum > 0 ? coveredSum / loadSum : 0,
    pvMwh: pvSum / 1000,
    windMwh: windSum / 1000,
    hydroMwh: hydroSum / 1000,
    monthlyCovered: monthCovered.map((value, month) => ((monthLoad[month] ?? 0) > 0 ? value / (monthLoad[month] ?? 1) : 0)),
  };
}
