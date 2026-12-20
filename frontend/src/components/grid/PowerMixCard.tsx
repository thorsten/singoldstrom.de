import type { GridMix, Summary } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { clockTime, formatNumber, formatPercent } from '../../lib/format';
import { StackedBar } from '../charts/StackedBar';
import { ChartTable } from '../dashboard/ChartTable';
import { mixColor } from './mixColors';

/** Balken und Kennzahlen des deutschen Strommix; auch im Kiosk genutzt */
export function PowerMixChart({ data }: { data: GridMix }) {
  return (
    <>
      <StackedBar
        label="Strommix Deutschland"
        segments={data.groups.map((group) => ({ key: group.key, label: group.label, value: group.mw, color: mixColor(group.key) }))}
      />
      <ChartTable
        caption="Strommix Deutschland nach Energieträger"
        head={['Energieträger', 'Leistung', 'Anteil']}
        rows={data.groups.map((group) => [group.label, `${formatNumber(group.mw)} MW`, formatPercent(group.share)])}
      />
    </>
  );
}

export function PowerMixCard() {
  const mix = useApi<GridMix>('/api/grid/mix');
  const summary = useApi<Summary>('/api/summary');
  const localShare = summary.status === 'ok' ? summary.data.consumption.shareNow : null;

  return (
    <section aria-labelledby="power-mix-heading" className="card">
      <h2 id="power-mix-heading" className="text-h2 font-semibold">
        Strommix Deutschland
      </h2>
      <div className="mt-4">
        {mix.status === 'ok' ? (
          mix.data.timestamp === null ? (
            <p>Gerade keine Daten.</p>
          ) : (
            <>
              <PowerMixChart data={mix.data} />
              <p className="mt-3 text-sm">
                {mix.data.renewableShare === null ? null : (
                  <>
                    <strong>{formatPercent(mix.data.renewableShare)} der Erzeugung sind erneuerbar</strong> (Sonne, Wasser, Wind,
                    Biomasse).{' '}
                  </>
                )}
                <span className="text-muted">Stand {clockTime(mix.data.timestamp)} Uhr.</span>
              </p>
            </>
          )
        ) : mix.status === 'error' ? (
          <p role="alert">Der Strommix ist gerade nicht verfügbar.</p>
        ) : (
          <p role="status" className="text-muted">
            Strommix wird geladen …
          </p>
        )}
      </div>
      {localShare !== null && localShare > 0 ? (
        <p className="mt-4 rounded-card bg-hint px-4 py-3 text-sm text-hint-text">
          Zum Vergleich: Schwabmünchen deckt gerade rund {formatPercent(localShare)} seines Bedarfs aus Sonne (geschätzt). Das ist
          ein Anteil am Verbrauch der Stadt; der Balken oben zeigt Anteile an der Erzeugung in ganz Deutschland.
        </p>
      ) : null}
      <p className="mt-3 text-xs text-muted">
        Öffentliche Nettostromerzeugung, Viertelstundenwerte. Energy-Charts veröffentlicht sie mit ein bis zwei Stunden Verzug.
        Quelle: Energy-Charts / Fraunhofer ISE (CC BY 4.0).
      </p>
    </section>
  );
}
