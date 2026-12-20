/**
 * Farben der Preis-Heatmap: fünf Stufen von günstig (nah an der Kartenfläche) bis teuer (kräftig), dazu eigene Farben für
 * „negativ“ und „kein Wert“. Im Dunkelmodus ist die günstigste Stufe die dunkelste, deshalb nennt der Text keine Helligkeit
 */
export const PRICE_STEPS = ['var(--sg-score-1)', 'var(--sg-score-2)', 'var(--sg-score-3)', 'var(--sg-score-4)', 'var(--sg-score-5)'] as const;
export const PRICE_NEGATIVE = 'var(--sg-price-negative)';
export const PRICE_NONE = 'var(--sg-track)';

/** Farbe eines Preises auf der Skala von 0 bis max (ct/kWh) */
export function priceColor(ct: number | null, max: number): string {
  if (ct === null) {
    return PRICE_NONE;
  }
  if (ct < 0) {
    return PRICE_NEGATIVE;
  }
  if (max <= 0) {
    return PRICE_STEPS[0];
  }
  const step = Math.min(PRICE_STEPS.length - 1, Math.floor((ct / max) * PRICE_STEPS.length));
  return PRICE_STEPS[step] ?? PRICE_STEPS[0];
}

/** Untere Grenze jeder Stufe in ct/kWh, für die Legende */
export function priceThresholds(max: number): number[] {
  return PRICE_STEPS.map((_, index) => Math.round(((Math.max(max, 0) * index) / PRICE_STEPS.length) * 10) / 10);
}

/** „12,5 ct/kWh“, negative Preise mit echtem Minuszeichen */
export function formatCents(ct: number): string {
  const value = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(Math.abs(ct));
  return `${ct < 0 ? '−' : ''}${value} ct/kWh`;
}
