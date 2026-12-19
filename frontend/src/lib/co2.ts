import { formatNumber } from './format';

/** Vermiedenes CO₂ als Schätzung: ab 1 t in ganzen Tonnen, darunter in 10-kg-Schritten */
export function formatCo2(kwh: number, gramsPerKwh: number): string {
  const kg = (kwh * gramsPerKwh) / 1000;
  if (kg >= 1000) {
    return `rund ${formatNumber(Math.round(kg / 1000))} t`;
  }
  if (kg < 10) {
    return 'weniger als 10 kg';
  }
  return `rund ${formatNumber(Math.round(kg / 10) * 10)} kg`;
}
