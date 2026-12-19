import { describe, expect, it } from 'vitest';
import { evShareSentence } from './evShareText';

const series = { ags: '09772200', name: 'Schwabmünchen', points: [ { period: '2023-01', share: 3.7 }, { period: '2026-10', share: 8.2 } ] };

describe('evShareSentence', () => {
  it('compares the latest with the first value', () => {
    expect(evShareSentence(series)).toBe('8,2 % der Pkw in Schwabmünchen fahren elektrisch, Anfang 2023 waren es 3,7 %.');
  });

  it('names the month when the series does not start in January', () => {
    expect(evShareSentence({ ...series, points: [{ period: '2023-04', share: 4 }, { period: '2026-10', share: 8.2 }] })).toContain('im April 2023 waren es 4,0 %');
  });

  it('works with a single value and without values', () => {
    expect(evShareSentence({ ...series, points: [{ period: '2026-10', share: 8.2 }] })).toBe('8,2 % der Pkw in Schwabmünchen fahren elektrisch.');
    expect(evShareSentence({ ...series, points: [] })).toBeNull();
  });
});
