import { renderHook } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { millisecondsUntilHour, useDailyReload } from './useDailyReload';

describe('useDailyReload', () => {
  it('reloads once at 04:00', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 20, 3, 59, 30));
    const reload = vi.fn();
    renderHook(() => useDailyReload(4, reload));

    vi.advanceTimersByTime(29_000);
    expect(reload).not.toHaveBeenCalled();
    vi.advanceTimersByTime(2_000);
    expect(reload).toHaveBeenCalledTimes(1);
    vi.advanceTimersByTime(60 * 60 * 1000);
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('waits until tomorrow when the hour has passed', () => {
    expect(millisecondsUntilHour(4, new Date(2026, 11, 20, 4, 0, 0))).toBe(24 * 60 * 60 * 1000);
    expect(millisecondsUntilHour(4, new Date(2026, 11, 20, 12, 0, 0))).toBe(16 * 60 * 60 * 1000);
    expect(millisecondsUntilHour(4, new Date(2026, 11, 20, 3, 0, 0))).toBe(60 * 60 * 1000);
  });

  it('does not reload after the page is gone', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 20, 3, 59, 30));
    const reload = vi.fn();
    const { unmount } = renderHook(() => useDailyReload(4, reload));
    unmount();

    vi.advanceTimersByTime(60_000);
    expect(reload).not.toHaveBeenCalled();
  });
});
