import { describe, expect, it } from 'vitest';
import { generation } from '../../test/fixtures';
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
});

describe('buildDayRows with hydropower', () => {
  const sparse = {
    ...generation,
    points: [
      { time: '2026-12-17T11:45:00+01:00', kw: 900, forecast: false },
      { time: '2026-12-17T12:00:00+01:00', kw: 1000, forecast: false },
      { time: '2026-12-17T12:15:00+01:00', kw: 950, forecast: true },
    ],
    previous: [{ time: '2026-12-16T12:00:00+01:00', kw: 700 }],
  };

  it('merges hydropower by clock time and adds rows the sun does not have', () => {
    const rows = buildDayRows(sparse, [
      { time: '2026-12-17T03:00:00+01:00', kw: 2100 },
      { time: '2026-12-17T12:00:00+01:00', kw: 1840 },
    ]);

    expect(rows.map((row) => row.slot)).toEqual(['03:00', '11:45', '12:00', '12:15']);
    expect(rows[0]).toEqual({ slot: '03:00', today: null, forecast: null, yesterday: null, hydro: 2100 });
    expect(rows[2]).toMatchObject({ slot: '12:00', today: 1000, yesterday: 700, hydro: 1840 });
    expect(rows[3]?.hydro).toBeNull();
  });

  it('leaves hydro null everywhere without hydropower points', () => {
    expect(buildDayRows(sparse).every((row) => row.hydro === null)).toBe(true);
    expect(buildDayRows(sparse, []).every((row) => row.hydro === null)).toBe(true);
  });
});
