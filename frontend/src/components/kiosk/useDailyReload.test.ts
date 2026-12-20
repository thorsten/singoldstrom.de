import { renderHook } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { millisecondsUntilHour, pageIsReachable, RETRY_MS, useDailyReload } from './useDailyReload';

const online = (): Promise<boolean> => Promise.resolve(true);

describe('useDailyReload', () => {
  it('reloads once at 04:00', async () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 20, 3, 59, 30));
    const reload = vi.fn();
    renderHook(() => useDailyReload(4, reload, online));

    await vi.advanceTimersByTimeAsync(29_000);
    expect(reload).not.toHaveBeenCalled();
    await vi.advanceTimersByTimeAsync(2_000);
    expect(reload).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(60 * 60 * 1000);
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('keeps the running page while the server is out of reach and reloads once it is back', async () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 20, 3, 59, 30));
    const reload = vi.fn();
    const reachable = vi.fn<() => Promise<boolean>>().mockResolvedValue(false);
    renderHook(() => useDailyReload(4, reload, reachable));

    await vi.advanceTimersByTimeAsync(31_000);
    expect(reachable).toHaveBeenCalledTimes(1);
    expect(reload).not.toHaveBeenCalled();

    await vi.advanceTimersByTimeAsync(RETRY_MS);
    expect(reachable).toHaveBeenCalledTimes(2);
    expect(reload).not.toHaveBeenCalled();

    reachable.mockResolvedValue(true);
    await vi.advanceTimersByTimeAsync(RETRY_MS);
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('stops asking after the page is gone', async () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date(2026, 11, 20, 3, 59, 30));
    const reload = vi.fn();
    const reachable = vi.fn<() => Promise<boolean>>().mockResolvedValue(false);
    const { unmount } = renderHook(() => useDailyReload(4, reload, reachable));
    await vi.advanceTimersByTimeAsync(31_000);
    unmount();

    await vi.advanceTimersByTimeAsync(3 * RETRY_MS);
    expect(reachable).toHaveBeenCalledTimes(1);
    expect(reload).not.toHaveBeenCalled();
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
    const { unmount } = renderHook(() => useDailyReload(4, reload, online));
    unmount();

    vi.advanceTimersByTime(60_000);
    expect(reload).not.toHaveBeenCalled();
  });

  describe('pageIsReachable', () => {
    it('asks the server for the page without the cache', async () => {
      const fetchMock = vi.fn().mockResolvedValue({ ok: true });
      vi.stubGlobal('fetch', fetchMock);

      await expect(pageIsReachable()).resolves.toBe(true);
      expect(fetchMock).toHaveBeenCalledWith(window.location.href, { cache: 'no-store' });
      vi.unstubAllGlobals();
    });

    it('is false on an error answer and without a network', async () => {
      vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false }));
      await expect(pageIsReachable()).resolves.toBe(false);
      vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));
      await expect(pageIsReachable()).resolves.toBe(false);
      vi.unstubAllGlobals();
    });
  });
});
