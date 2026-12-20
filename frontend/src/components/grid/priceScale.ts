/**
 * Farben der Preis-Heatmap (docs/DESIGN.md, price-0 bis price-6): zweiseitige Skala mit festen Stufen. Grün für negative
 * und sehr günstige Preise, Blaugrau für die Mitte, Orange bis Rot für teure. Die Grenzen kommen aus der Config
 * (app.grid.price_steps) über die API.
 */
export const PRICE_COLORS = [
  'var(--sg-price-0)',
  'var(--sg-price-1)',
  'var(--sg-price-2)',
  'var(--sg-price-3)',
  'var(--sg-price-4)',
  'var(--sg-price-5)',
  'var(--sg-price-6)',
] as const;

/** CSS-Klasse für „kein Wert“: schraffiert, damit es keine Farbe der Skala ist */
export const PRICE_NONE_CLASS = 'score-none';

const NUMBER = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 1 });

/**
 * Stufe eines Preises: 0 liegt unter der ersten Grenze, jede erreichte Grenze zählt eine Stufe weiter (die Grenze selbst
 * gehört zur höheren Stufe). null = kein Wert.
 */
export function priceLevel(ct: number | null, steps: readonly number[]): number | null {
  if (ct === null) {
    return null;
  }
  return steps.filter((bound) => ct >= bound).length;
}

/** Farbe einer Stufe; mehr Stufen als Farben teilen sich die letzte Farbe */
export function levelColor(level: number): string {
  return PRICE_COLORS[Math.max(0, Math.min(PRICE_COLORS.length - 1, level))] ?? PRICE_COLORS[0];
}

/** Beschriftung je Stufe für die Legende: „unter 0 ct“, „0–5 ct“, …, „ab 30 ct“ */
export function levelLabels(steps: readonly number[]): string[] {
  const first = steps[0];
  if (first === undefined) {
    return [];
  }
  const labels = [`unter ${NUMBER.format(first)} ct`];
  steps.forEach((bound, index) => {
    const next = steps[index + 1];
    labels.push(next === undefined ? `ab ${NUMBER.format(bound)} ct` : `${NUMBER.format(bound)}–${NUMBER.format(next)} ct`);
  });
  return labels;
}

/** „12,5 ct/kWh“, negative Preise mit echtem Minuszeichen */
export function formatCents(ct: number): string {
  const value = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(Math.abs(ct));
  return `${ct < 0 ? '−' : ''}${value} ct/kWh`;
}
