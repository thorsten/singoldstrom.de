import { useEffect } from 'react';

const DAY_MS = 24 * 60 * 60 * 1000;

/** Millisekunden bis zur nächsten vollen Stunde `hour` in Ortszeit des Geräts; ist sie gerade erreicht, bis morgen */
export function millisecondsUntilHour(hour: number, now: Date): number {
  const target = new Date(now);
  target.setHours(hour, 0, 0, 0);
  const wait = target.getTime() - now.getTime();
  return wait > 0 ? wait : wait + DAY_MS;
}

/** Abstand zwischen zwei Versuchen, solange der Server nicht antwortet */
export const RETRY_MS = 5 * 60 * 1000;

/** Fragt die Seite am Cache vorbei beim Server an; ohne Netz oder bei einer Fehlerantwort `false` */
export async function pageIsReachable(): Promise<boolean> {
  try {
    return (await fetch(window.location.href, { cache: 'no-store' })).ok;
  } catch {
    return false;
  }
}

/**
 * Ruft `reload` einmal zur nächsten vollen Stunde `hour` auf, damit ein neuer Stand auch auf einem Dauerbildschirm
 * ankommt. Kiosk-Seiten haben keinen Service Worker: Ein Neuladen ohne Netz endet auf der Fehlerseite des Browsers,
 * und dort läuft kein Skript mehr. Deshalb wird erst neu geladen, wenn der Server antwortet; bis dahin bleibt die
 * laufende Seite stehen und versucht es alle fünf Minuten wieder.
 */
export function useDailyReload(hour: number, reload: () => void, reachable: () => Promise<boolean> = pageIsReachable): void {
  useEffect(() => {
    let active = true;
    let timer = 0;
    const attempt = (): void => {
      void reachable().then((ok) => {
        if (!active) {
          return;
        }
        if (ok) {
          reload();
        } else {
          timer = window.setTimeout(attempt, RETRY_MS);
        }
      });
    };
    timer = window.setTimeout(attempt, millisecondsUntilHour(hour, new Date()));
    return () => {
      active = false;
      window.clearTimeout(timer);
    };
  }, [hour, reload, reachable]);
}
