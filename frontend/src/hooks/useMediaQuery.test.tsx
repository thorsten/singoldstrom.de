import { act, renderHook } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { useMediaQuery } from './useMediaQuery';

function stubMatchMedia(initial: boolean): { set: (matches: boolean) => void; removed: () => number } {
  let matches = initial;
  let removed = 0;
  const listeners = new Set<() => void>();
  vi.stubGlobal('matchMedia', (query: string) => ({
    get matches() {
      return matches;
    },
    media: query,
    addEventListener: (_type: string, listener: () => void) => listeners.add(listener),
    removeEventListener: (_type: string, listener: () => void) => {
      removed += 1;
      listeners.delete(listener);
    },
  }));

  return {
    set: (next) => {
      matches = next;
      listeners.forEach((listener) => listener());
    },
    removed: () => removed,
  };
}

describe('useMediaQuery', () => {
  it('follows the media query', () => {
    const media = stubMatchMedia(false);
    const { result, unmount } = renderHook(() => useMediaQuery('(max-width: 639px)'));
    expect(result.current).toBe(false);

    act(() => media.set(true));
    expect(result.current).toBe(true);

    unmount();
    expect(media.removed()).toBe(1);
  });

  it('starts with the current state', () => {
    stubMatchMedia(true);
    expect(renderHook(() => useMediaQuery('(max-width: 639px)')).result.current).toBe(true);
  });
});
