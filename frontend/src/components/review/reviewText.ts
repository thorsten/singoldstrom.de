import type { Equivalent } from '../../api/types';
import { equivalentSentences, formatCount } from '../../lib/equivalents';
import { formatNumber } from '../../lib/format';

const BERLIN_MONTH = new Intl.DateTimeFormat('en-US', { month: 'numeric', timeZone: 'Europe/Berlin' });
const MONTH = new Intl.DateTimeFormat('de-DE', { month: 'long', year: 'numeric', timeZone: 'UTC' });

/** Monat (1–12) in Schwabmünchen */
export function berlinMonth(date: Date): number {
  return Number(BERLIN_MONTH.format(date));
}

/** „2025-06“ → „Juni 2025“ */
export function monthLabel(month: string): string {
  return MONTH.format(new Date(`${month}-01T00:00:00Z`));
}

/** „2026-11“ → „/rueckblick/2026/11“ */
export function monthPath(month: string): string {
  return `/rueckblick/${month.replace('-', '/')}`;
}

/** Vergleich eines vollständigen Monats mit demselben Monat des Vorjahres */
export function monthChange(current: number, previous: number, previousMonth: string): string {
  const percent = previous > 0 ? Math.round(((current - previous) / previous) * 100) : 0;
  if (percent === 0) {
    return `So viel wie im ${monthLabel(previousMonth)}`;
  }
  return `${formatNumber(Math.abs(percent))} % ${percent > 0 ? 'mehr' : 'weniger'} als im ${monthLabel(previousMonth)}`;
}

export function yearChange(current: number, previous: number): string {
  const percent = previous > 0 ? Math.round(((current - previous) / previous) * 100) : 0;
  if (percent === 0) {
    return 'so viel wie im Vorjahr';
  }
  return `${formatNumber(Math.abs(percent))} % ${percent > 0 ? 'mehr' : 'weniger'} als im Vorjahr`;
}

/** Jahresmenge in Haushalte (Tagesbedarf × 365) und E-Auto-Kilometer */
export function yearlySentences(kwh: number, factors: Equivalent[]): string[] {
  const household = factors.find((factor) => factor.key === 'household_day');
  const sentences: string[] = [];
  if (household && household.kwh > 0) {
    const households = Math.round(kwh / (household.kwh * 365));
    sentences.push(`Das entspricht dem Jahresverbrauch von rund ${formatCount(households)} Haushalten.`);
  }
  return [...sentences, ...equivalentSentences(kwh, factors.filter((factor) => factor.key === 'ev_100km'))];
}
