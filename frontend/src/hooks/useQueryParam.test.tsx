import { act, renderHook } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { useQueryParam } from './useQueryParam';

describe('useQueryParam', () => {
  it('reads the value from the address', () => {
    window.history.replaceState(null, '', '/ladesaeulen?art=schnell');

    const { result } = renderHook(() => useQueryParam('art'));

    expect(result.current[0]).toBe('schnell');
  });

  it('writes the value to the address and keeps other parameters', () => {
    window.history.replaceState(null, '', '/ladesaeulen?frei=1');
    const { result } = renderHook(() => useQueryParam('art'));
    expect(result.current[0]).toBeNull();

    act(() => result.current[1]('normal'));

    expect(result.current[0]).toBe('normal');
    expect(window.location.search).toBe('?frei=1&art=normal');
  });

  it('removes the parameter for null', () => {
    window.history.replaceState(null, '', '/ladesaeulen?art=normal');
    const { result } = renderHook(() => useQueryParam('art'));

    act(() => result.current[1](null));

    expect(result.current[0]).toBeNull();
    expect(window.location.search).toBe('');
  });
});
