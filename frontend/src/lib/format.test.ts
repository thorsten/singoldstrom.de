import { describe, expect, it } from 'vitest';
import { clockTime, formatDate, formatDateTime, formatDuration, formatEnergy, formatEuro, formatNumber, formatPeak, formatPercent, formatPower } from './format';

// Intl liefert geschützte Leerzeichen; für die Vergleiche normalisieren
const n = (value: string): string => value.replace(/ | /g, ' ');

describe('format', () => {
  it('formats numbers the German way', () => {
    expect(formatNumber(3412)).toBe('3.412');
    expect(formatNumber(38.62, 1)).toBe('38,6');
  });

  it('switches units at sensible thresholds', () => {
    expect(formatPower(3412)).toBe('3.412 kW');
    expect(formatPower(12_340)).toBe('12,3 MW');
    expect(formatPeak(780.8)).toBe('781 kWp');
    expect(formatPeak(38_600)).toBe('38,6 MWp');
    expect(formatEnergy(812)).toBe('812 kWh');
    expect(formatEnergy(12_400)).toBe('12,4 MWh');
  });

  it('formats percentages', () => {
    expect(n(formatPercent(0.4826))).toBe('48 %');
    expect(n(formatPercent(0.028))).toBe('2,8 %');
  });

  it('formats times and dates in Berlin time', () => {
    expect(clockTime('2026-12-17T12:15:00+01:00')).toBe('12:15');
    expect(formatDate('2026-12-14T03:10:00+01:00')).toBe('14.12.2026');
    expect(n(formatDateTime('2026-12-17T11:00:00Z'))).toBe('17.12.2026, 12:00');
  });
});

describe('formatEuro', () => {
  it('rounds to whole euros', () => {
    expect(formatEuro(452.1)).toBe('452 €');
    expect(formatEuro(12345.6)).toBe('12.346 €');
  });
});

describe('formatDuration', () => {
  it('names hours and minutes', () => {
    expect(formatDuration(4)).toBe('4 Stunden');
    expect(formatDuration(1)).toBe('1 Stunde');
    expect(formatDuration(1.25)).toBe('1 Stunde 15 Minuten');
    expect(formatDuration(0.75)).toBe('45 Minuten');
    expect(formatDuration(0)).toBe('0 Stunden');
  });
});
