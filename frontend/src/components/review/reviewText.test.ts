import { describe, expect, it } from 'vitest';
import { meta } from '../../test/fixtures';
import { berlinMonth, monthLabel, yearChange, yearlySentences } from './reviewText';

describe('reviewText', () => {
  it('describes the change to the previous year', () => {
    expect(yearChange(110, 100)).toBe('10 % mehr als im Vorjahr');
    expect(yearChange(90, 100)).toBe('10 % weniger als im Vorjahr');
    expect(yearChange(100, 100)).toBe('so viel wie im Vorjahr');
    expect(yearChange(100, 0)).toBe('so viel wie im Vorjahr');
  });

  it('turns a year of energy into households and kilometres', () => {
    const sentences = yearlySentences(3_000_000, meta.equivalents);
    expect(sentences[0]).toBe('Das entspricht dem Jahresverbrauch von rund 1.002 Haushalten.');
    expect(sentences.some((sentence) => sentence.includes('E-Auto'))).toBe(true);
    expect(yearlySentences(3_000_000, [])).toEqual([]);
  });

  it('reads the month in Berlin', () => {
    // 31.12. 23:30 UTC is already January in Berlin
    expect(berlinMonth(new Date('2026-12-31T23:30:00Z'))).toBe(1);
    expect(berlinMonth(new Date('2026-06-15T12:00:00Z'))).toBe(6);
  });

  it('labels a month', () => {
    expect(monthLabel('2025-06')).toBe('Juni 2025');
  });
});
