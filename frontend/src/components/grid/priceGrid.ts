import type { GridPrices } from '../../api/types';

export type PriceDay = GridPrices['days'][number];

/** Die Preise gelten für die Gebotszone Deutschland/Luxemburg; die API rechnet in dieser Ortszeit */
export const PRICE_TIME_ZONE = 'Europe/Berlin';

// Eigene Tabelle statt Intl: Die Kurzform mit oder ohne Punkt hängt von der ICU-Version des Browsers ab
const WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

/** Senkrechte Hilfslinien bei diesen Stunden */
export const GUIDE_HOURS = [6, 12, 18];
export const AXIS_HOURS = [0, 6, 12, 18, 24];

/** „17.12.“ aus „2026-12-17“ */
export function shortDate(date: string): string {
  return `${date.slice(8, 10)}.${date.slice(5, 7)}.`;
}

/** „Do“ für weekday 4 (1 = Montag … 7 = Sonntag) */
export function weekdayShort(weekday: number): string {
  return WEEKDAYS[weekday - 1] ?? '';
}

export function isWeekend(weekday: number): boolean {
  return weekday === 6 || weekday === 7;
}

/** Beschriftung links neben der Zeile: „Morgen“, „Heute“ oder „Sa 12.12.“ */
export function rowLabel(day: PriceDay): string {
  if (day.kind === 'tomorrow') {
    return 'Morgen';
  }
  if (day.kind === 'today') {
    return 'Heute';
  }
  return `${weekdayShort(day.weekday)} ${shortDate(day.date)}`;
}

/** Ausgeschrieben für Tooltip und Tabelle: „Do., 17.12.“, heute und morgen mit dem Wort davor */
export function dayName(day: PriceDay): string {
  const name = `${weekdayShort(day.weekday)}., ${shortDate(day.date)}`;
  if (day.kind === 'tomorrow') {
    return `Morgen, ${name}`;
  }
  return day.kind === 'today' ? `Heute, ${name}` : name;
}

/**
 * Kleiner Abstand zwischen den Wochen: Die Zeilen laufen vom neuesten Tag abwärts, eine neue (ältere) Woche beginnt
 * also mit einem Sonntag. Über der ersten Zeile gibt es keinen Abstand.
 */
export function startsWeek(days: readonly PriceDay[], index: number): boolean {
  return index > 0 && days[index]?.weekday === 7;
}

/** „13:15“ für die Viertelstunde 53 */
export function slotTime(slot: number): string {
  return `${String(Math.floor(slot / 4)).padStart(2, '0')}:${String((slot % 4) * 15).padStart(2, '0')}`;
}

/** Datum und laufende Viertelstunde in der Ortszeit der Preise */
export function localNow(now: Date, timeZone: string = PRICE_TIME_ZONE): { date: string; slot: number } {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  }).formatToParts(now);
  const part = (type: Intl.DateTimeFormatPartTypes): string => parts.find((entry) => entry.type === type)?.value ?? '00';

  return {
    date: `${part('year')}-${part('month')}-${part('day')}`,
    slot: Number(part('hour')) * 4 + Math.floor(Number(part('minute')) / 15),
  };
}

/** Viertelstunde des „jetzt“-Markers in dieser Zeile; null, wenn die Zeile nicht der heutige Tag ist */
export function nowSlot(day: PriceDay, now: { date: string; slot: number }): number | null {
  return day.kind === 'today' && day.date === now.date ? now.slot : null;
}

/** Position einer Spalte in Prozent der Rasterbreite (Mitte der Spalte) */
export function columnCenter(column: number, columns: number): number {
  return ((column + 0.5) / columns) * 100;
}

/** „50 %“ aus 0.5, für die Legende der PV-Markierung */
export function sharePercent(share: number): string {
  return `${new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 }).format(share * 100)} %`;
}

/** Unter dieser Breite fasst die Heatmap nach Stunden zusammen (24 statt 96 Spalten) */
export const COMPACT_QUERY = '(max-width: 639px)';

/** „13–14 Uhr“ für die Stunde 13 */
export function hourRange(hour: number): string {
  return `${hour}–${hour + 1} Uhr`;
}

export function columnCount(hourly: boolean): number {
  return hourly ? 24 : 96;
}

/** Werte einer Zeile: Viertelstunden oder, schmal, die Stundenmittel aus der API */
export function cellValues(day: PriceDay, hourly: boolean): (number | null)[] {
  return hourly ? day.hours : day.slots;
}

/** „13:15 Uhr“ bzw. „13–14 Uhr“ */
export function cellTime(column: number, hourly: boolean): string {
  return hourly ? hourRange(column) : `${slotTime(column)} Uhr`;
}

/** Spalte einer Viertelstunde in der jeweiligen Ansicht */
export function slotColumn(slot: number, hourly: boolean): number {
  return hourly ? Math.floor(slot / 4) : slot;
}

/** Spalten einer Zeile mit PV-Markierung; leer, wenn die Markierung abgeschaltet ist */
export function sunColumns(day: PriceDay, enabled: boolean, hourly = false): ReadonlySet<number> {
  return new Set(enabled ? (hourly ? day.sunHours : day.sunSlots) : []);
}

export interface ActiveCell {
  day: number;
  column: number;
}

/**
 * Tastaturbedienung: Pfeiltasten wandern von Feld zu Feld, Pos1 und Ende springen an den Zeilenrand. Ohne aktives Feld
 * beginnt jede dieser Tasten beim Startfeld (die laufende Viertelstunde). null = die Taste gehört nicht dazu.
 */
export function moveActive(active: ActiveCell | null, key: string, rows: number, columns: number, start: ActiveCell): ActiveCell | null {
  if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(key) || rows === 0) {
    return null;
  }
  if (active === null) {
    return start;
  }
  const clamp = (value: number, max: number): number => Math.max(0, Math.min(max, value));
  switch (key) {
    case 'ArrowLeft':
      return { day: active.day, column: clamp(active.column - 1, columns - 1) };
    case 'ArrowRight':
      return { day: active.day, column: clamp(active.column + 1, columns - 1) };
    case 'ArrowUp':
      return { day: clamp(active.day - 1, rows - 1), column: active.column };
    case 'ArrowDown':
      return { day: clamp(active.day + 1, rows - 1), column: active.column };
    case 'Home':
      return { day: active.day, column: 0 };
    default:
      return { day: active.day, column: columns - 1 };
  }
}

/** Startfeld der Tastaturbedienung: die laufende Viertelstunde in der heutigen Zeile, sonst das erste Feld */
export function startCell(days: readonly PriceDay[], now: { date: string; slot: number }, hourly: boolean): ActiveCell {
  const day = days.findIndex((entry) => nowSlot(entry, now) !== null);
  return day === -1 ? { day: 0, column: 0 } : { day, column: slotColumn(now.slot, hourly) };
}

/** Der Tooltip steht über der Zeile; in den obersten Zeilen darunter, damit er die Kennzahlen nicht verdeckt */
export function tipBelow(dayIndex: number): boolean {
  return dayIndex < 2;
}
