import { useEffect } from 'react';

type WakeLockNavigator = Navigator & { wakeLock?: { request: (type: 'screen') => Promise<unknown> } };

/**
 * Hält den Bildschirm wach, wo der Browser das kann. Der Browser gibt die Sperre frei, sobald der Tab verdeckt ist;
 * deshalb wird sie neu angefragt, wenn er wieder sichtbar wird. Fehler (kein HTTPS, Energiesparmodus) sind egal.
 */
export function useWakeLock(): void {
  useEffect(() => {
    const request = (): void => {
      const wakeLock = (navigator as WakeLockNavigator).wakeLock;
      if (wakeLock && document.visibilityState === 'visible') {
        wakeLock.request('screen').catch(() => undefined);
      }
    };
    request();
    document.addEventListener('visibilitychange', request);
    return () => document.removeEventListener('visibilitychange', request);
  }, []);
}
