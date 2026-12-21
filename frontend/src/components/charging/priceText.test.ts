import { describe, expect, it } from 'vitest';
import type { ChargePointPrice } from '../../api/types';
import { priceLines } from './priceText';

const net: ChargePointPrice = { energy: 0.66, vatPercent: 19, taxIncluded: false, timeFee: false, updatedAt: '2026-11-18' };
const NOTE = 'Stand 18.11.2026, Quelle: MobiData BW, ohne Gewähr';

describe('priceLines', () => {
  it('adds the tax to a net price and shows both', () => {
    expect(priceLines([{ price: net }])).toEqual([{ text: 'Ad-hoc: 0,79 €/kWh (0,66 € netto + 19 % MwSt.)', note: NOTE }]);
  });

  it('keeps four decimals of the net price out of the gross price only', () => {
    expect(priceLines([{ price: { ...net, energy: 0.8403 } }])[0]?.text).toBe('Ad-hoc: 1,00 €/kWh (0,8403 € netto + 19 % MwSt.)');
  });

  it('shows a gross price as delivered', () => {
    expect(priceLines([{ price: { ...net, energy: 0.79, taxIncluded: true } }])[0]?.text).toBe('Ad-hoc: 0,79 €/kWh');
  });

  it('says so when the source does not state the tax', () => {
    expect(priceLines([{ price: { ...net, energy: 0.56, vatPercent: null } }])[0]?.text).toBe('Ad-hoc: 0,56 €/kWh (Steuer nicht angegeben)');
  });

  it('mentions a time fee without an amount', () => {
    expect(priceLines([{ price: { ...net, energy: 0.56, vatPercent: null, timeFee: true } }])[0]?.text).toBe(
      'Ad-hoc: 0,56 €/kWh (Steuer nicht angegeben), zuzüglich Zeitgebühr laut Betreiber',
    );
  });

  it('shows equal prices once and different ones in the order of the points', () => {
    const other = { ...net, energy: 0.57, updatedAt: '2026-12-20' };
    const lines = priceLines([{ price: net }, { price: null }, { price: other }, { price: { ...net } }]);

    expect(lines.map((line) => line.text)).toEqual([
      'Ad-hoc: 0,79 €/kWh (0,66 € netto + 19 % MwSt.)',
      'Ad-hoc: 0,68 €/kWh (0,57 € netto + 19 % MwSt.)',
    ]);
    expect(lines[1]?.note).toBe('Stand 20.12.2026, Quelle: MobiData BW, ohne Gewähr');
  });

  it('gives nothing without a price', () => {
    expect(priceLines([{ price: null }])).toEqual([]);
    expect(priceLines([])).toEqual([]);
  });
});
