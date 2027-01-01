import { useEffect, useState } from 'react';
import { clockTime } from '../../lib/format';

const CLOCK = new Intl.DateTimeFormat('de-DE', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Berlin' });

function Clock() {
  const [now, setNow] = useState(() => new Date());
  useEffect(() => {
    const timer = window.setInterval(() => setNow(new Date()), 1000);
    return () => window.clearInterval(timer);
  }, []);
  return <span className="font-semibold tabular-nums">{CLOCK.format(now)} Uhr</span>;
}

/** Fußzeile jeder Ansicht: Uhrzeit, Datenstand, Absender, Hinweis und Fortschritt der Ansichten */
export function KioskFooter({
  labels,
  active,
  paused,
  dataFrom,
}: {
  labels: string[];
  active: number;
  paused: boolean;
  /** ISO-Zeitpunkt der neuesten Schätzung */
  dataFrom: string | null;
}) {
  return (
    <footer className="kiosk-text flex flex-wrap items-center justify-between gap-x-8 gap-y-2 text-muted">
      <p className="flex flex-wrap items-center gap-x-6">
        <Clock />
        {dataFrom === null ? null : <span>Daten von {clockTime(dataFrom)} Uhr</span>}
        {paused ? <strong className="text-text">Pause</strong> : null}
      </p>
      {labels.length > 0 ? (
        <ol aria-label="Ansichten" className="flex items-center gap-[0.6em]">
          {labels.map((label, index) => (
            <li
              key={label}
              aria-current={index === active ? 'true' : undefined}
              className={`h-[0.5em] rounded-full ${index === active ? 'w-[1.6em] bg-text' : 'w-[0.5em] bg-line'}`}
            >
              <span className="sr-only">{label}</span>
            </li>
          ))}
        </ol>
      ) : null}
      <p className="flex flex-wrap items-center gap-x-6">
        <span>Schätzung, kein offizielles Angebot der Stadt</span>
        <span className="font-semibold text-text">singoldstrom.de</span>
      </p>
    </footer>
  );
}
