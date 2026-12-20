import { describe, expect, it } from 'vitest';
import type { GridForecast } from '../../api/types';
import { generation, gridForecast } from '../../test/fixtures';
import { buildDayRows, nowSlot } from './dayChartData';

describe('buildDayRows', () => {
  it('splits actual and forecast and joins them at the last actual value', () => {
    const rows = buildDayRows(generation);
    expect(rows).toHaveLength(96);

    const noon = rows.find((row) => row.slot === '12:00');
    expect(noon?.today).toBeGreaterThan(0);
    expect(noon?.forecast).toBe(noon?.today);
    expect(rows.find((row) => row.slot === '12:15')?.today).toBeNull();
    expect(rows.find((row) => row.slot === '12:15')?.forecast).toBeGreaterThan(0);
    expect(rows.find((row) => row.slot === '11:45')?.forecast).toBeNull();
    expect(rows[0]?.yesterday).toBe(0);
    expect(nowSlot(generation)).toBe('12:00');
  });

  it('handles days without forecast or data', () => {
    const past = { ...generation, points: generation.points.map((point) => ({ ...point, forecast: false })) };
    expect(buildDayRows(past).every((row) => row.forecast === null)).toBe(true);
    expect(nowSlot({ ...generation, points: [] })).toBeNull();
    expect(buildDayRows({ ...generation, points: [], previous: [] })).toEqual([]);
  });

  const forecast = (points: [string, number | null, number | null][]): GridForecast => ({
    date: '2026-12-17',
    fetchedAt: '2026-12-17T11:30:00+01:00',
    points: points.map(([time, solarMw, loadMw]) => ({ time, solarMw, loadMw })),
    source: 'Energy-Charts',
  });
  const at = (rows: ReturnType<typeof buildDayRows>, slot: string) => rows.find((row) => row.slot === slot);

  it('normalises each German series to its own day maximum', () => {
    const rows = buildDayRows(
      generation,
      forecast([
        ['2026-12-17T12:00:00+01:00', 40_000, 60_000],
        ['2026-12-17T13:00:00+01:00', 50_000, 30_000],
      ]),
    );
    expect(at(rows, '12:00')).toMatchObject({ germanySolar: 0.8, germanyLoad: 1 });
    expect(at(rows, '13:00')).toMatchObject({ germanySolar: 1, germanyLoad: 0.5 });
    // Slots without a forecast point stay empty, the city's values stay as they were
    expect(at(rows, '12:15')).toMatchObject({ germanySolar: null, germanyLoad: null });
    expect(at(rows, '12:00')?.today).toBe(at(buildDayRows(generation), '12:00')?.today);
  });

  it('merges an hourly load forecast with quarter-hourly solar values', () => {
    const rows = buildDayRows(generation, gridForecast);
    expect(rows).toHaveLength(96);
    // Die Glockenkurve der Fixture hat ihre Spitze eine Viertelstunde nach 12:00
    expect(at(rows, '12:00')?.germanySolar).toBeGreaterThan(0.99);
    expect(Math.max(...rows.map((row) => row.germanySolar ?? 0))).toBe(1);
    expect(at(rows, '12:15')?.germanySolar).toBeGreaterThan(0.9);
    expect(at(rows, '12:15')?.germanyLoad).toBeNull();
    expect(at(rows, '18:00')?.germanyLoad).toBe(1);
    expect(at(rows, '00:00')?.germanyLoad).toBeCloseTo(40_000 / 60_000);
  });

  it('drops a series that is all zero or all missing and keeps the other', () => {
    const rows = buildDayRows(
      generation,
      forecast([
        ['2026-12-17T02:00:00+01:00', 0, 40_000],
        ['2026-12-17T03:00:00+01:00', 0, 50_000],
        ['2026-12-17T04:00:00+01:00', null, null],
      ]),
    );
    expect(rows.every((row) => row.germanySolar === null)).toBe(true);
    expect(at(rows, '03:00')?.germanyLoad).toBe(1);

    const none = buildDayRows(generation, forecast([['2026-12-17T02:00:00+01:00', null, null]]));
    expect(none.every((row) => row.germanySolar === null && row.germanyLoad === null)).toBe(true);
  });

  it('ignores negative forecast values when looking for the maximum and never shows less than zero', () => {
    const rows = buildDayRows(
      generation,
      forecast([
        ['2026-12-17T02:00:00+01:00', -5, 10],
        ['2026-12-17T03:00:00+01:00', 10, 20],
      ]),
    );
    expect(at(rows, '02:00')?.germanySolar).toBe(0);
    expect(at(rows, '03:00')?.germanySolar).toBe(1);
  });

  it('adds rows for slots the generation does not have and keeps them sorted', () => {
    const rows = buildDayRows({ ...generation, points: [], previous: [] }, forecast([
      ['2026-12-17T13:00:00+01:00', 5, 5],
      ['2026-12-17T09:00:00+01:00', 10, 10],
    ]));
    expect(rows.map((row) => row.slot)).toEqual(['09:00', '13:00']);
    expect(rows[0]).toMatchObject({ today: null, forecast: null, yesterday: null, germanySolar: 1 });
  });

  it('survives the repeated hour of the October clock change', () => {
    const rows = buildDayRows(
      { ...generation, points: [], previous: [] },
      forecast([
        ['2026-10-25T02:00:00+02:00', 0, 100],
        ['2026-10-25T02:00:00+01:00', 0, 80],
        ['2026-10-25T03:00:00+01:00', 0, 50],
      ]),
    );
    expect(rows.map((row) => row.slot)).toEqual(['02:00', '03:00']);
    // One row per clock time: the later value wins
    expect(rows[0]?.germanyLoad).toBe(0.8);
  });

  it('is the old result without a forecast', () => {
    for (const row of buildDayRows(generation)) {
      expect(row.germanySolar).toBeNull();
      expect(row.germanyLoad).toBeNull();
    }
    expect(buildDayRows(generation, null)).toEqual(buildDayRows(generation));
    expect(buildDayRows(generation, { ...gridForecast, points: [] })).toEqual(buildDayRows(generation));
  });
});
