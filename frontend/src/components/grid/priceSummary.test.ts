import { describe, expect, it } from 'vitest';
import { gridPrices, gridPricesWithTomorrow } from '../../test/fixtures';
import { hourRange, type PriceDay } from './priceGrid';
import { barDomain, dayBar, formatHours, heatmapLabel, hourName, typicalExtremes, typicalLabel, typicalRows } from './priceSummary';

const STEPS = [0, 5, 10, 15, 20, 30];
const day = (average: number | null, min: number | null, max: number | null): PriceDay => ({ date: '2026-12-16', kind: 'past', weekday: 3, average, min, max, slots: [], hours: [], sunSlots: [], sunHours: [] });

describe('hour names', () => {
  it('names an hour as a range with weekday and date', () => {
    expect(hourRange(13)).toBe('13–14 Uhr');
    expect(hourRange(23)).toBe('23–24 Uhr');
    expect(hourName({ date: '2026-12-17', hour: 13, price: 6.5 }, gridPrices.days)).toBe('Do., 17.12., 13–14 Uhr');
    expect(hourName({ date: '2026-11-01', hour: 0, price: 1 }, gridPrices.days)).toBe('01.11., 0–1 Uhr');
  });

  it('formats negative hours with quarter hours as decimals', () => {
    expect(formatHours(61)).toBe('61 Std.');
    expect(formatHours(0.25)).toBe('0,25 Std.');
    expect(formatHours(0)).toBe('0 Std.');
  });
});

describe('heatmapLabel', () => {
  it('puts the key message into the label', () => {
    expect(heatmapLabel(gridPrices, false)).toBe(
      'Börsenstrompreise je Viertelstunde vom 15.12. bis 17.12.: im Mittel 11,3 ct/kWh, günstigste Stunde 6,5 ct/kWh am Do., 17.12., 13–14 Uhr, ' +
        'teuerste Stunde 15,3 ct/kWh am Do., 17.12., 18–19 Uhr, 0,25 Stunden mit negativem Preis. Ein Tag je Zeile, neuester oben.',
    );
  });

  it('says hours in the compact view and copes without a summary', () => {
    const empty = { ...gridPrices, days: [], summary: { average: null, cheapestHour: null, dearestHour: null, negativeHours: 0 } };
    expect(heatmapLabel(empty, true)).toBe('Börsenstrompreise je Stunde vom 15.12. bis 17.12.: 0 Stunden mit negativem Preis. Ein Tag je Zeile, neuester oben.');
  });
});

describe('barDomain', () => {
  it('runs from zero to the top step bound', () => {
    expect(barDomain([day(12, 5, 18)], STEPS)).toEqual({ min: 0, max: 30 });
  });

  it('opens below zero for negative prices and is not stretched by a single peak', () => {
    expect(barDomain([day(12, -8.2, 99.4), day(6, 1, 9)], STEPS)).toEqual({ min: -8.2, max: 30 });
  });

  it('grows with a daily mean above the top bound and survives days without prices', () => {
    expect(barDomain([day(41.5, 30, 60), day(null, null, null)], STEPS)).toEqual({ min: 0, max: 41.5 });
    expect(barDomain([], [])).toEqual({ min: 0, max: 1 });
  });
});

describe('dayBar', () => {
  it('draws the mean from zero and the whisker from min to max', () => {
    expect(dayBar(day(15, 6, 24), { min: 0, max: 30 })).toEqual({ zero: 0, barFrom: 0, barTo: 50, whiskerFrom: 20, whiskerTo: 80, clipped: false });
  });

  it('cuts a peak above the scale and says so', () => {
    expect(dayBar(day(12, 3, 99.4), { min: 0, max: 30 })).toMatchObject({ whiskerTo: 100, clipped: true });
  });

  it('grows to the left for a negative mean', () => {
    expect(dayBar(day(-5, -10, 10), { min: -10, max: 30 })).toEqual({ zero: 25, barFrom: 12.5, barTo: 25, whiskerFrom: 0, whiskerTo: 50, clipped: false });
  });

  it('has no bar without prices', () => {
    expect(dayBar(day(null, null, null), { min: 0, max: 30 })).toBeNull();
  });
});

describe('typical day', () => {
  const rows = typicalRows(gridPrices.typicalDay);

  it('pairs the mean of every quarter hour with today', () => {
    expect(rows).toHaveLength(96);
    expect(rows[53]).toEqual({ slot: '13:15', typical: 4.2, today: -4.2 });
    expect(rows[8]).toEqual({ slot: '02:00', typical: 12.5, today: null });
  });

  it('finds the cheapest and the most expensive quarter hour', () => {
    expect(typicalExtremes(rows)).toMatchObject({ low: { slot: '13:15', typical: 4.2 }, high: { slot: '18:00', typical: 21.8 } });
    expect(typicalExtremes(typicalRows({ slots: [null, null], today: [null, null] }))).toBeNull();
  });

  it('puts the key message into words', () => {
    expect(typicalLabel(rows, 30)).toBe(
      'Typischer Tag im Mittel der letzten 30 Tage: am günstigsten um 13:15 Uhr mit 4,2 ct/kWh, am teuersten um 18:00 Uhr mit 21,8 ct/kWh. Dazu die Preise von heute.',
    );
    expect(typicalLabel([], 30)).toBe('Typischer Tag: noch keine Preise.');
  });

  it('keeps the fixture with tomorrow consistent', () => {
    expect(gridPricesWithTomorrow.days[0]).toMatchObject({ kind: 'tomorrow', average: 7, min: 7, max: 7 });
  });
});
