import '@testing-library/jest-dom/vitest';
import { cleanup, configure } from '@testing-library/react';
import { afterEach, vi } from 'vitest';

// Charts are loaded with React.lazy; on a busy or cold worker the dynamic import
// (Recharts) can take longer than the default 1000 ms of the findBy* queries.
// Under coverage in Docker on macOS it took over 5 s. Stays below testTimeout in vite.config.ts,
// so a query that never matches fails with its own message instead of a bare test timeout.
configure({ asyncUtilTimeout: 15_000 });

document.documentElement.dataset.center = '48.1789,10.7578';

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
  vi.useRealTimers();
  window.localStorage.clear();
  // Filter stehen in der Adresse (useQueryParam)
  window.history.replaceState(null, '', '/');
  document.documentElement.removeAttribute('data-theme');
  document.documentElement.dataset.center = '48.1789,10.7578';
});

// jsdom has no matchMedia
if (!window.matchMedia) {
  Object.defineProperty(window, 'matchMedia', {
    writable: true,
    value: (query: string): MediaQueryList => ({
      matches: false,
      media: query,
      onchange: null,
      addListener: () => undefined,
      removeListener: () => undefined,
      addEventListener: () => undefined,
      removeEventListener: () => undefined,
      dispatchEvent: () => false,
    }),
  });
}

// Recharts' ResponsiveContainer braucht ResizeObserver, jsdom hat keinen
if (!('ResizeObserver' in window)) {
  class ResizeObserverStub {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
  }
  Object.defineProperty(window, 'ResizeObserver', { writable: true, value: ResizeObserverStub });
  Object.defineProperty(globalThis, 'ResizeObserver', { writable: true, value: ResizeObserverStub });
}
