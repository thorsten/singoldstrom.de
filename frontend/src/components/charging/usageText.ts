import type { ChargingType, ChargingUsageGroup, ChargingUsageStation } from '../../api/types';
import { formatNumber } from '../../lib/format';

/** Ganze Prozent: die Auslastung ist ein Mittel über Wochen, Nachkommastellen täuschten Genauigkeit vor */
export function usagePercent(share: number): string {
  return `${formatNumber(share * 100)} %`;
}

const GROUP_NAME: Record<ChargingType, string> = { fast: 'Schnelllader', normal: 'Normallader' };

/** „Schnelllader sind im Schnitt zu 18 % belegt und an 97 % der Zeit betriebsbereit.“ */
export function groupSentence(type: ChargingType, group: ChargingUsageGroup): string {
  const parts = [
    group.occupancy === null ? null : `im Schnitt zu ${usagePercent(group.occupancy)} belegt`,
    group.availability === null ? null : `an ${usagePercent(group.availability)} der Zeit betriebsbereit`,
  ].filter((part) => part !== null);
  return `${GROUP_NAME[type]} sind ${parts.join(' und ')}.`;
}

/** Zeilen für die Standort-Details; die Verfügbarkeit nur, wenn sie auffällig niedrig ist */
export function stationLines(usage: ChargingUsageStation, lowAvailability = 0.95): string[] {
  const lines: string[] = [];
  if (usage.occupancy !== null) {
    const busiest = usage.busiestHour === null ? '' : `, am vollsten gegen ${usage.busiestHour} Uhr`;
    lines.push(`Im Schnitt zu ${usagePercent(usage.occupancy)} belegt${busiest}`);
  }
  if (usage.availability !== null && usage.availability < lowAvailability) {
    lines.push(`an ${usagePercent(usage.availability)} der Zeit betriebsbereit`);
  }
  return lines;
}
