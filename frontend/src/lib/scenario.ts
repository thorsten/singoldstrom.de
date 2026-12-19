export interface SimulationInput {
  year: number;
  pvPerKwp: number[];
  consumptionKw: number[];
  kwp: number;
  storageKwh: number;
  /** Wirkungsgrad eines vollen Zyklus; je Richtung √η */
  efficiency: number;
}

export interface SimulationResult {
  balanceShare: number;
  coveredShare: number;
  pvMwh: number;
  monthlyCovered: number[];
}

const HOUR_MS = 3_600_000;

/** Stundenweise, gierig: Überschuss lädt, Defizit entlädt; kein Netzladen, Start leer, keine Leistungsgrenze */
export function simulate({ year, pvPerKwp, consumptionKw, kwp, storageKwh, efficiency }: SimulationInput): SimulationResult {
  const oneWay = Math.sqrt(efficiency);
  const start = Date.UTC(year, 0, 1);
  const monthLoad = new Array<number>(12).fill(0);
  const monthCovered = new Array<number>(12).fill(0);
  let soc = 0;
  let pvSum = 0;
  let loadSum = 0;
  let coveredSum = 0;

  consumptionKw.forEach((load, hour) => {
    const pv = (pvPerKwp[hour] ?? 0) * kwp;
    const direct = Math.min(pv, load);
    let covered = direct;
    if (pv > load) {
      soc = Math.min(storageKwh, soc + (pv - load) * oneWay);
    } else {
      const fromStorage = Math.min(soc * oneWay, load - pv);
      soc -= fromStorage / oneWay;
      covered += fromStorage;
    }
    const month = new Date(start + hour * HOUR_MS).getUTCMonth();
    monthLoad[month] = (monthLoad[month] ?? 0) + load;
    monthCovered[month] = (monthCovered[month] ?? 0) + covered;
    pvSum += pv;
    loadSum += load;
    coveredSum += covered;
  });

  return {
    balanceShare: loadSum > 0 ? pvSum / loadSum : 0,
    coveredShare: loadSum > 0 ? coveredSum / loadSum : 0,
    pvMwh: pvSum / 1000,
    monthlyCovered: monthCovered.map((value, month) => ((monthLoad[month] ?? 0) > 0 ? value / (monthLoad[month] ?? 1) : 0)),
  };
}
