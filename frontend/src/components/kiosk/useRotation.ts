import { useCallback, useEffect, useState } from 'react';

export interface Rotation {
  index: number;
  paused: boolean;
  next: () => void;
  previous: () => void;
  toggle: () => void;
}

/**
 * Wechselt alle `seconds` Sekunden zur nächsten von `count` Ansichten. Leertaste pausiert, Pfeiltasten blättern; nach
 * dem Blättern beginnt die Zeit neu. `index` liegt immer unter `count`, auch wenn Ansichten wegfallen.
 */
export function useRotation(count: number, seconds: number): Rotation {
  const [position, setPosition] = useState(0);
  const [paused, setPaused] = useState(false);
  const index = count > 0 ? position % count : 0;

  const next = useCallback(() => setPosition((current) => (count > 0 ? ((current % count) + 1) % count : 0)), [count]);
  const previous = useCallback(
    () => setPosition((current) => (count > 0 ? ((current % count) - 1 + count) % count : 0)),
    [count],
  );
  const toggle = useCallback(() => setPaused((current) => !current), []);

  useEffect(() => {
    if (paused || count < 2) {
      return undefined;
    }
    const timer = window.setTimeout(next, seconds * 1000);
    return () => window.clearTimeout(timer);
  }, [paused, count, seconds, index, next]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent): void => {
      if (event.key === ' ') {
        event.preventDefault();
        toggle();
      } else if (event.key === 'ArrowRight') {
        next();
      } else if (event.key === 'ArrowLeft') {
        previous();
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [next, previous, toggle]);

  return { index, paused, next, previous, toggle };
}
