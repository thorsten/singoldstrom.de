import type { Now } from '../api/types';
import { useApi } from '../hooks/useApi';
import { useBareTheme } from '../lib/bareTheme';
import { clockTime, formatEnergy, formatPercent, formatPower } from '../lib/format';

/** Alle 5 Minuten neu laden, öfter ändert sich die Schätzung nicht */
const POLL_MS = 5 * 60 * 1000;
const DASH = '–';

/**
 * Schlanke Ansicht zum Einbetten in fremde Seiten (iframe): ohne Kopf, Navigation und Footer, ohne lokalen Speicher.
 * Die Schrift wächst mit dem Rahmen (Container-Einheiten), nutzbar ab 240 × 160 px.
 */
export function WidgetPage() {
  useBareTheme();
  const now = useApi<Now>('/api/now', POLL_MS);
  const data: Now | null = now.status === 'ok' ? now.data : null;

  return (
    <main className="h-dvh w-full bg-surface text-text" style={{ containerType: 'size' }}>
      <div className="flex h-full flex-col justify-between" style={{ padding: 'clamp(0.5rem, 4cqmin, 1.5rem)' }}>
        <div>
          <p className="font-semibold text-muted" style={{ fontSize: 'clamp(0.75rem, 6cqmin, 1.25rem)' }}>
            Schwabmünchen erzeugt gerade
          </p>
          {now.status === 'error' ? (
            <p role="alert" className="font-display font-semibold" style={{ fontSize: 'clamp(1.25rem, 12cqmin, 3rem)' }}>
              Gerade keine Daten
            </p>
          ) : (
            <p className="font-display font-semibold leading-tight tabular-nums" style={{ fontSize: 'clamp(1.75rem, 22cqmin, 6rem)' }}>
              {data?.pvKw == null ? DASH : formatPower(data.pvKw)}
            </p>
          )}
        </div>
        <dl className="grid grid-cols-2 gap-x-3" style={{ fontSize: 'clamp(0.75rem, 6cqmin, 1.25rem)' }}>
          <div>
            <dt className="text-muted">Heute bisher</dt>
            <dd className="font-semibold tabular-nums">{data?.todayKwh == null ? DASH : formatEnergy(data.todayKwh)}</dd>
          </div>
          <div>
            <dt className="text-muted">Eigenversorgung</dt>
            <dd className="font-semibold tabular-nums">
              {data?.selfSufficiencyNow == null ? DASH : formatPercent(data.selfSufficiencyNow)}
            </dd>
          </div>
        </dl>
        <p className="text-muted" style={{ fontSize: 'clamp(0.625rem, 4.5cqmin, 0.875rem)' }}>
          {data ? `Stand ${clockTime(data.timestamp)} Uhr · ` : ''}Schätzung · kein offizielles Angebot der Stadt ·{' '}
          <a href="https://singoldstrom.de" target="_blank" rel="noopener noreferrer" className="font-semibold text-normal underline">
            singoldstrom.de
          </a>
        </p>
      </div>
    </main>
  );
}
