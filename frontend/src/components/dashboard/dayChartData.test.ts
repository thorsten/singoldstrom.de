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
