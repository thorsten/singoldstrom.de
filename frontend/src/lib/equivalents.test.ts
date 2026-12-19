import { describe, expect, it } from 'vitest';
import { equivalentSentences, formatCount } from './equivalents';

const FACTORS = [
  { key: 'household_day', kwh: 8.2, source: 'x' },
  { key: 'ev_100km', kwh: 18, source: 'x' },
  { key: 'coffee', kwh: 0.025, source: 'x' },
  { key: 'phone_charge', kwh: 0.015, source: 'x' },
  { key: 'unknown', kwh: 1, source: 'x' },
];

describe('equivalentSentences', () => {
  it('builds one sentence per known factor', () => {
    const sentences = equivalentSentences(10_250, FACTORS);
    expect(sentences).toHaveLength(4);
    expect(sentences[0]).toBe('Das reicht für den Tagesbedarf von 1.250 Haushalten.');
    expect(sentences[1]).toBe('Damit fährt ein E-Auto 56.900 km. Bis zum Mond reicht das trotzdem nicht.');
    expect(sentences[2]).toBe('Genug für 410.000 Tassen Kaffee. Müdigkeit ist damit offiziell kein Energieproblem mehr.');
    expect(sentences[3]).toBe('Oder 683.333 Handyladungen. Das Ladekabel suchen muss man trotzdem selbst.');
  });

  it('switches the moon joke beyond the distance to the moon', () => {
    expect(equivalentSentences(80_000, FACTORS)[1]).toContain('Das reicht bis zum Mond.');
  });

  it('skips factors below one unit and returns nothing at night', () => {
    expect(equivalentSentences(0, FACTORS)).toEqual([]);
    expect(equivalentSentences(5, FACTORS).some((s) => s.includes('Haushalt'))).toBe(false);
  });

  it('uses the singular for exactly one', () => {
    expect(equivalentSentences(8.2, FACTORS)[0]).toBe('Das reicht für den Tagesbedarf von einem Haushalt.');
  });
});

describe('formatCount', () => {
  it('abbreviates millions', () => {
    expect(formatCount(2_345_678)).toBe('2,3 Mio.');
    expect(formatCount(999_999)).toBe('999.999');
  });
});
