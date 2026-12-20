import type { CityMix, CityMixGroup } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { formatDate, formatNumber, formatPercent, formatPower } from '../../lib/format';
import { StackedBar } from '../charts/StackedBar';
import { mixColor } from '../grid/mixColors';
import { ChartTable } from './ChartTable';

const units = (count: number): string => `${formatNumber(count)} ${count === 1 ? 'Anlage' : 'Anlagen'}`;

/** Balken, kleine Gruppen und Brennstoffe des Strommix der Stadt; auch im Kiosk genutzt */
export function CityMixChart({ data }: { data: CityMix }) {
  const sized = data.groups.filter((group): group is CityMixGroup & { kw: number } => group.kw !== null);
  const small = data.groups.filter((group) => group.kw === null);
  const fuels = data.groups.find((group) => group.key === 'thermal')?.fuels ?? [];

  return (
    <>
      <StackedBar
        label="Installierte Leistung nach Art"
        segments={sized.map((group) => ({
          key: group.key,
          label: group.label,
          value: group.kw,
          color: mixColor(group.key),
          detail: `${units(group.units)} · ${formatPower(group.kw)}`,
        }))}
      />
      {small.map((group) => (
        <p key={group.key} className="mt-2 text-sm">
          {group.label}: {units(group.units)}, zu wenige für eine Leistungsangabe.
        </p>
      ))}
      {fuels.length > 0 ? (
        <p className="mt-2 text-sm">
          Blockheizkraftwerke nach Brennstoff: {fuels.map((fuel) => `${formatNumber(fuel.units)} ${fuel.label}`).join(', ')}.
        </p>
      ) : null}
      <ChartTable
        caption="Installierte Leistung der Stadt nach Art der Erzeugung"
        head={['Art', 'Anlagen', 'Leistung', 'Anteil']}
        rows={data.groups.map((group) => [
          group.label,
          formatNumber(group.units),
          group.kw === null ? '–' : formatPower(group.kw),
          group.share === null ? '–' : formatPercent(group.share),
        ])}
      />
    </>
  );
}

/**
 * Strommix der Stadt: installierte Leistung aller Erzeugungsanlagen aus dem Marktstammdatenregister. Sonne und Wasserkraft haben
 * einen Live-Wert (Wasserkraft: Schätzung aus Abflusspegeln). Lädt selbst und zeigt bei Fehler oder ohne Daten nichts.
 */
export function CityMixCard() {
  const mix = useApi<CityMix>('/api/mix');
  if (mix.status !== 'ok' || mix.data.groups.length === 0) {
    return null;
  }
  const { solarNowKw, hydroNowKw, solarNowShareOfCapacity, asOf } = mix.data;

  return (
    <div className="container-page mt-8">
      <section aria-labelledby="city-mix-heading" className="card">
        <h2 id="city-mix-heading" className="text-h2 font-semibold">
          Strommix der Stadt
        </h2>
        <p className="mt-1 text-muted">Was in Schwabmünchen Strom erzeugen kann: installierte Leistung aller gemeldeten Anlagen.</p>
        <div className="mt-4">
          <CityMixChart data={mix.data} />
        </div>
        {solarNowKw !== null && solarNowShareOfCapacity !== null ? (
          <p className="mt-3">
            Die Sonne liefert gerade rund <strong>{formatPower(solarNowKw)}</strong>, das sind {formatPercent(solarNowShareOfCapacity)} der
            installierten Solarleistung (geschätzt).
          </p>
        ) : null}
        {hydroNowKw !== null ? (
          <p className="mt-3">
            Die Wasserkraft liefert gerade rund <strong>{formatPower(hydroNowKw)}</strong> (geschätzt aus den Abflusspegeln an Wertach und
            Singold).
          </p>
        ) : null}
        <p className="mt-2 text-sm text-muted">
          {hydroNowKw === null
            ? 'Für Wasserkraft und Blockheizkraftwerke gibt es keine Live-Werte.'
            : 'Für Blockheizkraftwerke gibt es keine Live-Werte.'}{' '}
          Gezeigt ist die installierte Leistung, nicht die Erzeugung.
          {asOf === null ? null : <> Stand des Marktstammdatenregisters: {formatDate(asOf)}.</>}
        </p>
      </section>
    </div>
  );
}
