import { useEffect } from 'react';

const DAY_MS = 24 * 60 * 60 * 1000;

/** Millisekunden bis zur nächsten vollen Stunde `hour` in Ortszeit des Geräts; ist sie gerade erreicht, bis morgen */
export function millisecondsUntilHour(hour: number, now: Date): number {
  const target = new Date(now);
  target.setHours(hour, 0, 0, 0);
  const wait = target.getTime() - now.getTime();
  return wait > 0 ? wait : wait + DAY_MS;
}

/** Ruft `reload` einmal zur nächsten vollen Stunde `hour` auf, damit ein neuer Stand auch auf einem Dauerbildschirm ankommt */
export function useDailyReload(hour: number, reload: () => void): void {
  useEffect(() => {
    const timer = window.setTimeout(reload, millisecondsUntilHour(hour, new Date()));
    return () => window.clearTimeout(timer);
  }, [hour, reload]);
}
