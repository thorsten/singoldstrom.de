import type { GridFrequency } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { formatNumber } from '../../lib/format';
import { FrequencyGauge, FrequencyGaugeSkeleton } from './FrequencyGauge';

const POLL_MS = 30_000;
/** Ab diesem Alter des Messwerts gilt die Anzeige als verzögert (üblich sind zwei bis drei Minuten) */
const DELAYED_AFTER_SECONDS = 300;

/** Messwert mit Tacho; lädt alle 30 Sekunden neu, solange der Tab sichtbar ist */
export function FrequencyReading({ data }: { data: GridFrequency }) {
  return (
    <>
      <FrequencyGauge hz={data.hz} deviationMhz={data.deviationMhz} scale={data.scale} />
      <p className="mt-2 text-center font-display font-semibold tabular-nums">
        <span className="text-4xl">{formatNumber(data.hz, 3)}</span>
        <span className="ml-2 text-xl text-muted">Hz</span>
      </p>
      <p className="mt-1 text-center text-sm text-muted">
        Stand {data.timestamp.slice(11, 19)} Uhr
        {data.ageSeconds > DELAYED_AFTER_SECONDS ? (
          <>
            {' · '}
            <strong className="text-text">Daten verzögert</strong>
          </>
        ) : null}
      </p>
    </>
  );
}

export function FrequencyCard() {
  const frequency = useApi<GridFrequency>('/api/grid/frequency', POLL_MS, { pauseWhenHidden: true });

  return (
    <section aria-labelledby="frequency-heading" className="card">
      <h2 id="frequency-heading" className="text-h2 font-semibold">
        Netzfrequenz
      </h2>
      <div className="mt-4">
        {frequency.status === 'ok' ? (
          <FrequencyReading data={frequency.data} />
        ) : frequency.status === 'error' ? (
          <p role="alert">Die Netzfrequenz ist gerade nicht verfügbar.</p>
        ) : (
          // Gleicher Aufbau wie der Messwert, damit die Karte beim Eintreffen der Daten nicht wächst
          <div role="status">
            <FrequencyGaugeSkeleton />
            <p className="mt-2 text-center font-display font-semibold tabular-nums" aria-hidden="true">
              <span className="text-4xl">–</span>
              <span className="ml-2 text-xl text-muted">Hz</span>
            </p>
            <p className="mt-1 text-center text-sm text-muted">Netzfrequenz wird geladen …</p>
          </div>
        )}
      </div>
      <p className="mt-4 max-w-prose text-sm">
        Im europäischen Stromnetz schwingt der Wechselstrom 50-mal pro Sekunde. Wird gerade mehr Strom verbraucht als erzeugt,
        sinkt die Frequenz leicht, im umgekehrten Fall steigt sie. Kraftwerke und Speicher gleichen das laufend aus; im
        markierten Bereich von {frequency.status === 'ok' ? formatNumber(frequency.data.scale.normalMhz) : '20'} Millihertz um
        den Sollwert greift die Regelung noch nicht ein.
      </p>
      <p className="mt-2 text-xs text-muted">
        Die Messwerte kommen mit zwei bis drei Minuten Verzug. Quelle: Energy-Charts / Fraunhofer ISE, Messort Freiburg.
      </p>
    </section>
  );
}
