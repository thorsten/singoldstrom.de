import { useEffect, useState } from 'react';

export type ApiState<T> = { status: 'loading' } | { status: 'error'; error: string } | { status: 'ok'; data: T };

/**
 * Lädt JSON von der eigenen API. Mit pollMs wird regelmäßig neu geladen (Live-Kachel: 5 Minuten);
 * dabei bleiben die alten Daten sichtbar, bis neue da sind. Mit pauseWhenHidden ruht das Nachladen, solange
 * der Tab nicht sichtbar ist (Netzfrequenz: alle 30 Sekunden).
 */
export function useApi<T>(url: string, pollMs?: number, options?: { pauseWhenHidden?: boolean }): ApiState<T> {
  const pauseWhenHidden = options?.pauseWhenHidden === true;
  const [state, setState] = useState<ApiState<T>>({ status: 'loading' });

  useEffect(() => {
    let active = true;
    const controller = new AbortController();

    const load = async (): Promise<void> => {
      try {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
        if (!response.ok) {
          throw new Error(`HTTP ${response.status}`);
        }
        const data = (await response.json()) as T;
        if (active) {
          setState({ status: 'ok', data });
        }
      } catch (error) {
        if (active && !(error instanceof DOMException && error.name === 'AbortError')) {
          setState((previous) =>
            previous.status === 'ok' ? previous : { status: 'error', error: error instanceof Error ? error.message : 'Fehler' },
          );
        }
      }
    };

    void load();
    const hidden = (): boolean => pauseWhenHidden && document.visibilityState === 'hidden';
    const timer = pollMs
      ? window.setInterval(() => {
          if (!hidden()) {
            void load();
          }
        }, pollMs)
      : undefined;
    const onVisible = (): void => {
      if (!hidden()) {
        void load();
      }
    };
    if (pollMs && pauseWhenHidden) {
      document.addEventListener('visibilitychange', onVisible);
    }

    return () => {
      active = false;
      controller.abort();
      document.removeEventListener('visibilitychange', onVisible);
      if (timer !== undefined) {
        window.clearInterval(timer);
      }
    };
  }, [url, pollMs, pauseWhenHidden]);

  return state;
}
