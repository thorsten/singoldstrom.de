import { act, fireEvent, renderHook } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useRotation } from './useRotation';

const advance = (seconds: number): void => {
  act(() => {
    vi.advanceTimersByTime(seconds * 1000);
  });
};
const key = (name: string): void => {
  act(() => {
    fireEvent.keyDown(window, { key: name });
  });
};

describe('useRotation', () => {
  beforeEach(() => {
    vi.useFakeTimers();
  });

  it('advances after the interval and wraps around', () => {
    const { result } = renderHook(() => useRotation(3, 20));
    expect(result.current.index).toBe(0);

    advance(19);
    expect(result.current.index).toBe(0);
    advance(1);
    expect(result.current.index).toBe(1);
    advance(20);
    expect(result.current.index).toBe(2);
    advance(20);
    expect(result.current.index).toBe(0);
  });

  it('pauses and resumes with the space key', () => {
    const { result } = renderHook(() => useRotation(3, 20));

    key(' ');
    expect(result.current.paused).toBe(true);
    advance(60);
    expect(result.current.index).toBe(0);

    key(' ');
    expect(result.current.paused).toBe(false);
    advance(20);
    expect(result.current.index).toBe(1);
  });

  it('steps with the arrow keys', () => {
    const { result } = renderHook(() => useRotation(3, 20));

    key('ArrowRight');
    expect(result.current.index).toBe(1);
    key('ArrowLeft');
    key('ArrowLeft');
    expect(result.current.index).toBe(2);
    key('Enter');
    expect(result.current.index).toBe(2);
  });

  it('starts the interval anew after a manual step', () => {
    const { result } = renderHook(() => useRotation(3, 20));

    advance(15);
    key('ArrowRight');
    advance(15);
    expect(result.current.index).toBe(1);
    advance(5);
    expect(result.current.index).toBe(2);
  });

  it('stays in range when the number of slides shrinks', () => {
    const { result, rerender } = renderHook(({ count }) => useRotation(count, 20), { initialProps: { count: 3 } });
    key('ArrowRight');
    key('ArrowRight');
    expect(result.current.index).toBe(2);

    rerender({ count: 1 });
    expect(result.current.index).toBe(0);
    advance(40);
    expect(result.current.index).toBe(0);

    rerender({ count: 0 });
    expect(result.current.index).toBe(0);
    key('ArrowRight');
    expect(result.current.index).toBe(0);
  });

  it('removes its listeners and timers', () => {
    const { result, unmount } = renderHook(() => useRotation(3, 20));
    unmount();
    advance(60);
    fireEvent.keyDown(window, { key: 'ArrowRight' });
    expect(result.current.index).toBe(0);
    expect(vi.getTimerCount()).toBe(0);
  });
});
