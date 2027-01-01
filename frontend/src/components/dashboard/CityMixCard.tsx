import type { CityMix, CityMixGroup } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { FOSSIL_CHP_NOTE } from '../../lib/chp';
import { formatDate, formatNumber, formatPercent, formatPower } from '../../lib/format';
import { StackedBar } from '../charts/StackedBar';
import { mixColor } from '../grid/mixColors';
import { ChartTable } from './ChartTable';

const units = (count: number): string => `${formatNumber(count)} ${count === 1 ? 'Anlage' : 'Anlagen'}`;

/** Balken, kleine Gruppen und Energieträger der Kraft-Wärme-Kopplung im Strommix der Stadt; auch im Kiosk genutzt */
export function CityMixChart({ data }: { data: CityMix }) {
  const sized = data.groups.filter((group): group is CityMixGroup & { kw: number } => group.kw !== null);
  const small = data.groups.filter((group) => group.kw === null);
  const withFuels = data.groups.filter((group) => (group.fuels ?? []).length > 0);
  const fossil = data.groups.some((group) => group.key === 'chp-fossil');

  return (
    <>
      <StackedBar
        label="Installierte Leistung nach Art"
        segments={sized.map((group) => ({
          key: group.key,
          label: group.label,
          value: group.kw,
          color: mixColor(group.key),
          detail: `${units(group.units)}, ${formatPower(group.kw)}`,
        }))}
      />
      {small.map((group) => (
        <p key={group.key} className="mt-2 text-sm">
          {group.label}: {units(group.units)}, zu wenige für eine Leistungsangabe.
        </p>
      ))}
      {withFuels.map((group) => (
        <p key={group.key} className="mt-2 text-sm">
          {group.label}, Anlagen nach Energieträger:{' '}
          {(group.fuels ?? []).map((fuel) => `${formatNumber(fuel.units)} ${fuel.label}`).join(', ')}.
        </p>
      ))}
      {fossil ? (
        <p className="mt-2 text-sm" data-testid="chp-fossil-note">
          Kraft-Wärme-Kopplung (Erdgas): {FOSSIL_CHP_NOTE} Sie zählt nicht als erneuerbar und geht weder in die Live-Werte noch in die
          Eigenversorgungsquote oder das vermiedene CO₂ ein.
        </p>
      ) : null}
      {data.renewableShare !== null && data.renewableShare < 1 ? (
        <p className="mt-2 text-sm">
          Erneuerbar sind {formatPower(data.renewableKw)} der installierten Leistung ({formatPercent(data.renewableShare)}).
        </p>
      ) : null}
      <ChartTable
        caption="Installierte Leistung der Stadt nach Art der Erzeugung"
        head={['Art', 'Einordnung', 'Anlagen', 'Leistung', 'Anteil']}
        rows={data.groups.map((group) => [
          group.label,
          group.renewable ? 'erneuerbar' : 'fossil',
          formatNumber(group.units),
          group.kw === null ? '–' : formatPower(group.kw),
          group.share === null ? '–' : formatPercent(group.share),
        ])}
      />
    </>
  );
}

/**
 * Strommix der Stadt: installierte Leistung aller Erzeugungsanlagen aus dem Marktstammdatenregister. Nur die Sonne hat
 * einen Live-Wert; für Wasserkraft und Kraft-Wärme-Kopplung gibt es keine Quelle, die sich automatisch abrufen ließe.
 * Fossile Kraft-Wärme-Kopplung ist eine eigene Kategorie. Lädt selbst und zeigt bei Fehler oder ohne Daten nichts.
 */
export function CityMixCard() {
  const mix = useApi<CityMix>('/api/mix');
  if (mix.status !== 'ok' || mix.data.groups.length === 0) {
    return null;
  }
  const { solarNowKw, solarNowShareOfCapacity, asOf } = mix.data;

  return (
    <div className="container-page mt-8">
      <section aria-labelledby="city-mix-heading" className="card">
        <div className="flex flex-wrap items-baseline justify-between gap-2">
          <h2 id="city-mix-heading" className="text-h2 font-semibold">
            Strommix der Stadt
          </h2>
          <a className="text-sm text-muted underline" href="/methodik#strommix">
            So rechnen wir
          </a>
        </div>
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
        <p className="mt-2 text-sm text-muted">
          Für Wasserkraft und Kraft-Wärme-Kopplung gibt es keine Live-Werte.
          {asOf === null ? null : <> Stand des Marktstammdatenregisters: {formatDate(asOf)}.</>}
        </p>
      </section>
    </div>
  );
}
