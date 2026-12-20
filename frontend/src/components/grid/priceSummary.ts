import type { GridPriceHour, GridPrices } from '../../api/types';
import { hourRange, shortDate, slotTime, weekdayShort, type PriceDay } from './priceGrid';
import { formatCents } from './priceScale';

/** „Di., 08.12., 13–14 Uhr“; der Wochentag kommt aus den Tagen der Antwort */
export function hourName(hour: GridPriceHour, days: readonly PriceDay[]): string {
  const day = days.find((entry) => entry.date === hour.date);
  const weekday = day ? `${weekdayShort(day.weekday)}., ` : '';
  return `${weekday}${shortDate(hour.date)}, ${hourRange(hour.hour)}`;
}

/** „61 Std.“ bzw. „61,25 Std.“: Stunden mit negativem Preis, Viertelstunden als Nachkommastellen */
export function formatHours(hours: number): string {
  return `${new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 }).format(hours)} Std.`;
}

export interface BarDomain {
  min: number;
  max: number;
}

/**
 * Gemeinsame Skala der Tagesbalken: von null (oder dem tiefsten negativen Preis) bis zur obersten Stufengrenze bzw. dem
 * höchsten Tagesmittel. Einzelne Spitzen darüber werden abgeschnitten, sonst staucht ein Ausreißer alle Balken.
 */
export function barDomain(days: readonly PriceDay[], steps: readonly number[]): BarDomain {
  const lows = days.map((day) => day.min).filter((value): value is number => value !== null);
  const averages = days.map((day) => day.average).filter((value): value is number => value !== null);
  return { min: Math.min(0, ...lows), max: Math.max(steps[steps.length - 1] ?? 0, ...averages, 1) };
}

export interface DayBar {
  /** Alles in Prozent der Balkenbreite */
  zero: number;
  barFrom: number;
  barTo: number;
  whiskerFrom: number;
  whiskerTo: number;
  /** Das Maximum liegt über der Skala und ist abgeschnitten */
  clipped: boolean;
}

/** Balken (Tagesmittel ab null) und Strich (Min bis Max) eines Tages; null ohne Preise */
export function dayBar(day: PriceDay, domain: BarDomain): DayBar | null {
  if (day.average === null || day.min === null || day.max === null) {
    return null;
  }
  const position = (value: number): number => {
    const share = (Math.min(Math.max(value, domain.min), domain.max) - domain.min) / (domain.max - domain.min);
    return Math.round(share * 1000) / 10;
  };
  const zero = position(0);
  const average = position(day.average);

  return {
    zero,
    barFrom: Math.min(zero, average),
    barTo: Math.max(zero, average),
    whiskerFrom: position(day.min),
    whiskerTo: position(day.max),
    clipped: day.max > domain.max,
  };
}

export interface TypicalRow {
  /** „13:15“ */
  slot: string;
  typical: number | null;
  today: number | null;
}

export function typicalRows(typicalDay: GridPrices['typicalDay']): TypicalRow[] {
  return typicalDay.slots.map((typical, index) => ({ slot: slotTime(index), typical, today: typicalDay.today[index] ?? null }));
}

/** Günstigste und teuerste Viertelstunde des typischen Tages; null ohne Werte */
export function typicalExtremes(rows: readonly TypicalRow[]): { low: TypicalRow & { typical: number }; high: TypicalRow & { typical: number } } | null {
  const present = rows.filter((row): row is TypicalRow & { typical: number } => row.typical !== null);
  const first = present[0];
  if (first === undefined) {
    return null;
  }
  return present.reduce((extremes, row) => ({ low: row.typical < extremes.low.typical ? row : extremes.low, high: row.typical > extremes.high.typical ? row : extremes.high }), {
    low: first,
    high: first,
  });
}

/** Kernaussage des Charts „typischer Tag“ für das aria-label */
export function typicalLabel(rows: readonly TypicalRow[], days: number): string {
  const extremes = typicalExtremes(rows);
  if (extremes === null) {
    return 'Typischer Tag: noch keine Preise.';
  }
  return (
    `Typischer Tag im Mittel der letzten ${days} Tage: am günstigsten um ${extremes.low.slot} Uhr mit ${formatCents(extremes.low.typical)}, ` +
    `am teuersten um ${extremes.high.slot} Uhr mit ${formatCents(extremes.high.typical)}. Dazu die Preise von heute.`
  );
}

/** Kernaussage der Heatmap für das aria-label */
export function heatmapLabel(data: GridPrices, hourly: boolean): string {
  const first = data.days[data.days.length - 1];
  const last = data.days[0];
  const { average, cheapestHour, dearestHour, negativeHours } = data.summary;
  const parts = [
    average === null ? null : `im Mittel ${formatCents(average)}`,
    cheapestHour === null ? null : `günstigste Stunde ${formatCents(cheapestHour.price)} am ${hourName(cheapestHour, data.days)}`,
    dearestHour === null ? null : `teuerste Stunde ${formatCents(dearestHour.price)} am ${hourName(dearestHour, data.days)}`,
    `${formatHours(negativeHours).replace('Std.', 'Stunden')} mit negativem Preis`,
  ].filter((part): part is string => part !== null);

  return (
    `Börsenstrompreise je ${hourly ? 'Stunde' : 'Viertelstunde'} vom ${shortDate(first?.date ?? data.from)} bis ${shortDate(last?.date ?? data.to)}: ` +
    `${parts.join(', ')}. Ein Tag je Zeile, neuester oben.`
  );
}
