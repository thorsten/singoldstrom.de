import type { ChargePointPrice } from '../../api/types';
import { formatDate, formatNumber } from '../../lib/format';

/** Netto wie geliefert: zwei Stellen, bei feineren Tarifen (0,8403 €) vier */
function netAmount(value: number): string {
  const fine = Math.abs(value * 100 - Math.round(value * 100)) > 1e-6;
  return formatNumber(value, fine ? 4 : 2);
}

/**
 * „Ad-hoc: 0,79 €/kWh (0,66 € netto + 19 % MwSt.)“. Eco-Movement liefert netto mit Steuersatz, chargecloud ohne
 * Steuerangabe; dann bleibt der Preis, wie er kommt, mit dem Hinweis. Zeitgebühren nennt die Quelle nicht verlässlich,
 * deshalb nur der Hinweis ohne Betrag.
 */
function priceText(price: ChargePointPrice): string {
  let text: string;
  if (price.taxIncluded) {
    text = `Ad-hoc: ${formatNumber(price.energy, 2)} €/kWh`;
  } else if (price.vatPercent === null) {
    text = `Ad-hoc: ${formatNumber(price.energy, 2)} €/kWh (Steuer nicht angegeben)`;
  } else {
    const gross = price.energy * (1 + price.vatPercent / 100);
    text = `Ad-hoc: ${formatNumber(gross, 2)} €/kWh (${netAmount(price.energy)} € netto + ${formatNumber(price.vatPercent)} % MwSt.)`;
  }
  return price.timeFee ? `${text}, zuzüglich Zeitgebühr laut Betreiber` : text;
}

/** Eine Zeile je unterschiedlichem Preis, in der Reihenfolge der Ladepunkte */
export function priceLines(points: { price: ChargePointPrice | null }[]): { text: string; note: string }[] {
  const lines: { text: string; note: string }[] = [];
  for (const { price } of points) {
    if (price === null) continue;
    const text = priceText(price);
    if (lines.some((line) => line.text === text)) continue;
    lines.push({ text, note: `Stand ${formatDate(price.updatedAt)}, Quelle: MobiData BW, ohne Gewähr` });
  }
  return lines;
}
