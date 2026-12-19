import type { Equivalent } from '../api/types';
import { formatNumber } from './format';

const MOON_KM = 384_400;

export function formatCount(value: number): string {
  return value >= 1_000_000 ? `${formatNumber(value / 1_000_000, 1)} Mio.` : formatNumber(value);
}

type Template = (count: number) => string;

const TEMPLATES: Record<string, Template> = {
  household_day: (n) =>
    n === 1 ? 'Das reicht für den Tagesbedarf von einem Haushalt.' : `Das reicht für den Tagesbedarf von ${formatCount(n)} Haushalten.`,
  ev_100km: (n) => {
    const km = n * 100;
    const joke = km < MOON_KM ? 'Bis zum Mond reicht das trotzdem nicht.' : 'Das reicht bis zum Mond.';
    return `Damit fährt ein E-Auto ${formatCount(km)} km. ${joke}`;
  },
  coffee: (n) => `Genug für ${formatCount(n)} ${n === 1 ? 'Tasse' : 'Tassen'} Kaffee. Müdigkeit ist damit offiziell kein Energieproblem mehr.`,
  phone_charge: (n) => `Oder ${formatCount(n)} ${n === 1 ? 'Handyladung' : 'Handyladungen'}. Das Ladekabel suchen muss man trotzdem selbst.`,
};

/** Sätze für den heutigen Ertrag; Faktoren unter einer ganzen Einheit und unbekannte Schlüssel fallen weg */
export function equivalentSentences(kwh: number, factors: Equivalent[]): string[] {
  return factors.flatMap((factor) => {
    const template = TEMPLATES[factor.key];
    const count = factor.kwh > 0 ? Math.floor(kwh / factor.kwh + 1e-9) : 0;
    return template && count >= 1 ? [template(count)] : [];
  });
}
