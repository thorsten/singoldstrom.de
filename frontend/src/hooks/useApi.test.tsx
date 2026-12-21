import { act, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { resetInitialData } from '../lib/initialData';
import { useApi } from './useApi';

const ok = (body: unknown): Response => new Response(JSON.stringify(body), { status: 200 });

function embed(data: Record<string, unknown>): void {
  const script = document.createElement('script');
  script.type = 'application/json';
  script.id = 'initial-data';
  script.textContent = JSON.stringify(data);
  document.head.append(script);
}

afterEach(() => {
  document.getElementById('initial-data')?.remove();
  resetInitialData();
});

describe('useApi', () => {
  it('starts with the data embedded in the page and still loads fresh data', async () => {
    embed({ '/api/x': { a: 1 } });
    vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(ok({ a: 2 }))));
    const { result } = renderHook(() => useApi<{ a: number }>('/api/x'));

    expect(result.current).toEqual({ status: 'ok', data: { a: 1 } });
    await waitFor(() => expect(result.current).toEqual({ status: 'ok', data: { a: 2 } }));
  });

  it('uses the embedded data only once: a later visit starts with loading', async () => {
    embed({ '/api/x': { a: 1 } });
    vi.stubGlobal('fetch', vi.fn(() => new Promise<Response>(() => undefined)));
    const first = renderHook(() => useApi<{ a: number }>('/api/x'));
    expect(first.result.current.status).toBe('ok');
    first.unmount();

    const second = renderHook(() => useApi<{ a: number }>('/api/x'));
    expect(second.result.current.status).toBe('loading');
    second.unmount();
  });

  it('keeps the embedded data when loading fails', async () => {
    embed({ '/api/x': { a: 1 } });
    vi.stubGlobal('fetch', vi.fn(() => Promise.reject(new Error('down'))));
    const { result } = renderHook(() => useApi<{ a: number }>('/api/x'));

    await act(async () => {
      await Promise.resolve();
    });
    expect(result.current).toEqual({ status: 'ok', data: { a: 1 } });
  });

  it('loads data', async () => {
    vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(ok({ a: 1 }))));
    const { result } = renderHook(() => useApi<{ a: number }>('/api/x'));

    expect(result.current.status).toBe('loading');
    await waitFor(() => expect(result.current).toEqual({ status: 'ok', data: { a: 1 } }));
  });

  it('reports HTTP and network errors', async () => {
    vi.stubGlobal('fetch', vi.fn(() => Promise.resolve(new Response('', { status: 503 }))));
    const { result } = renderHook(() => useApi('/api/x'));
    await waitFor(() => expect(result.current).toEqual({ status: 'error', error: 'HTTP 503' }));

    vi.stubGlobal('fetch', vi.fn(() => Promise.reject('offline')));
    const second = renderHook(() => useApi('/api/y'));
    await waitFor(() => expect(second.result.current).toEqual({ status: 'error', error: 'Fehler' }));
  });

  it('polls and keeps old data when a refresh fails', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const fetchMock = vi
      .fn()
      .mockResolvedValueOnce(ok({ v: 1 }))
      .mockRejectedValueOnce(new Error('down'))
      .mockResolvedValueOnce(ok({ v: 2 }));
    vi.stubGlobal('fetch', fetchMock);

    const { result, unmount } = renderHook(() => useApi<{ v: number }>('/api/live', 1000));
    await waitFor(() => expect(result.current).toEqual({ status: 'ok', data: { v: 1 } }));

    await act(async () => {
      await vi.advanceTimersByTimeAsync(1000);
    });
    expect(result.current).toEqual({ status: 'ok', data: { v: 1 } });

    await act(async () => {
      await vi.advanceTimersByTimeAsync(1000);
    });
    await waitFor(() => expect(result.current).toEqual({ status: 'ok', data: { v: 2 } }));
    expect(fetchMock).toHaveBeenCalledTimes(3);
    unmount();
  });

  it('ignores aborted requests after unmount', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn((_url: string, init: RequestInit) => new Promise((_, reject) => init.signal?.addEventListener('abort', () => reject(new DOMException('x', 'AbortError'))))),
    );
    const { result, unmount } = renderHook(() => useApi('/api/slow'));
    unmount();
    expect(result.current.status).toBe('loading');
  });

  it('skips polls while the tab is hidden and catches up when it shows again', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const fetchMock = vi.fn(() => Promise.resolve(ok({ v: 1 })));
    vi.stubGlobal('fetch', fetchMock);
    let visibility: DocumentVisibilityState = 'visible';
    vi.spyOn(document, 'visibilityState', 'get').mockImplementation(() => visibility);

    const { result, unmount } = renderHook(() => useApi<{ v: number }>('/api/live', 1000, { pauseWhenHidden: true }));
    await waitFor(() => expect(result.current.status).toBe('ok'));
    expect(fetchMock).toHaveBeenCalledTimes(1);

    visibility = 'hidden';
    await act(async () => {
      await vi.advanceTimersByTimeAsync(3000);
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);

    visibility = 'visible';
    await act(async () => {
      document.dispatchEvent(new Event('visibilitychange'));
      await vi.advanceTimersByTimeAsync(0);
    });
    expect(fetchMock).toHaveBeenCalledTimes(2);
    unmount();
    vi.useRealTimers();
  });

  it('does not load at all when disabled', async () => {
    const fetchMock = vi.fn(() => Promise.resolve(new Response('{"value":1}', { status: 200 })));
    vi.stubGlobal('fetch', fetchMock);
    const { result, rerender } = renderHook(({ enabled }) => useApi<{ value: number }>('/api/x', 1000, { enabled }), {
      initialProps: { enabled: false },
    });

    await new Promise((resolve) => setTimeout(resolve, 10));
    expect(fetchMock).not.toHaveBeenCalled();
    expect(result.current.status).toBe('loading');

    rerender({ enabled: true });
    await waitFor(() => expect(result.current.status).toBe('ok'));
    expect(fetchMock).toHaveBeenCalledTimes(1);
  });
});
