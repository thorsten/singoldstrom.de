import type { Co2Meta, Consumption, Equivalent, LiveData, SolarShare } from '../../api/types';
import { formatCo2 } from '../../lib/co2';
import { equivalentSentences } from '../../lib/equivalents';
import { clockTime, formatEnergy, formatNumber, formatPercent } from '../../lib/format';
import { EquivalentLine } from './EquivalentLine';

/**
 * Überschrift und Erklärsatz stehen sofort (LCP), Zahl und Kacheln kommen mit den Daten.
 * live = null: Daten laden noch; error: Laden fehlgeschlagen.
 */
export function LiveTile({
  live,
  consumption = null,
  equivalents,
  co2 = null,
  solarShare = null,
  error = false,
}: {
  live: LiveData | null;
  consumption?: Consumption | null;
  equivalents?: Equivalent[] | undefined;
  co2?: Co2Meta | null;
  solarShare?: SolarShare | null;
  error?: boolean;
}) {
  const delta = live && live.yesterdayKwh > 0 ? (live.todayKwhForecast - live.yesterdayKwh) / live.yesterdayKwh : null;
  const value = (format: (data: LiveData) => string): string => (live ? format(live) : '–');

  return (
    <section aria-labelledby="live-heading" className="flex flex-col justify-center">
      <p className="flex items-center gap-2.5 text-sm font-semibold text-hero-muted">
        <span className="live-dot inline-block h-2.5 w-2.5 rounded-full bg-sun" aria-hidden="true" />
        Live-Schätzung{live?.timestamp ? `, Stand ${clockTime(live.timestamp)} Uhr` : ''}
      </p>
      <h1 id="live-heading" className="mt-3 font-display text-2xl font-medium text-white sm:text-3xl">
        Schwabmünchen erzeugt gerade
      </h1>
      <p className="mt-1 font-display font-semibold leading-none text-white tabular-nums" data-testid="live-kw">
        <span className="text-live-mobile sm:text-live">{value((data) => formatNumber(data.currentKw))}</span>
        <span className="ml-3 text-3xl font-medium text-hero-muted sm:text-4xl">kW</span>
      </p>
      {consumption?.shareNow != null && consumption.shareNow > 0 ? (
        <p className="mt-3 text-hero-muted" data-testid="self-sufficiency">
          Das deckt gerade rund <strong className="text-white">{formatPercent(consumption.shareNow)}</strong> des Strombedarfs
          der Stadt (geschätzt).
        </p>
      ) : consumption?.shareToday != null ? (
        <p className="mt-3 text-hero-muted" data-testid="self-sufficiency">
          Heute bisher: <strong className="text-white">{formatPercent(consumption.shareToday)}</strong> des Strombedarfs aus
          Sonnenstrom.
        </p>
      ) : null}
      <SolarShareLine share={solarShare} />
      {live && equivalents ? <EquivalentLine sentences={equivalentSentences(live.todayKwhSoFar, equivalents)} /> : null}
      {live && co2 && live.todayKwhSoFar > 0 ? (
        <p className="mt-2 text-hero-muted" data-testid="co2-today">
          Heute bisher {formatCo2(live.todayKwhSoFar, co2.gramsPerKwh)} CO₂ vermieden (geschätzt).
        </p>
      ) : null}
      {error ? (
        <p role="alert" className="mt-4 text-hero-muted">
          Die Live-Schätzung konnte nicht geladen werden.
        </p>
      ) : null}
      {live?.greenCharging ? (
        <p className="mt-4">
          <a href="/ladesaeulen" className="inline-flex min-h-11 items-center gap-2 rounded-full bg-sun px-4 font-semibold text-[#0b1330]">
            Jetzt grün laden
          </a>
        </p>
      ) : null}
      <p className="mt-4 max-w-xl text-hero-muted">
        Geschätzt aus allen Solaranlagen der Stadt im Marktstammdatenregister und der aktuellen Sonneneinstrahlung.{' '}
        <a href="/methodik" className="underline hover:text-white">
          So rechnen wir
        </a>
      </p>
      <dl className="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <Tile label="Heute bisher" value={value((data) => formatEnergy(data.todayKwhSoFar))} />
        <Tile
          label="Prognose heute"
          value={value((data) => formatEnergy(data.todayKwhForecast))}
          note={delta === null ? undefined : `${delta >= 0 ? '+' : '−'}${formatNumber(Math.abs(delta) * 100)} % zu gestern`}
        />
        <Tile label="Gestern" value={value((data) => formatEnergy(data.yesterdayKwh))} />
        <Tile
          label="Eigenversorgung heute"
          value={consumption?.shareToday != null ? formatPercent(consumption.shareToday) : '–'}
          note="geschätzt"
        />
      </dl>
    </section>
  );
}

/**
 * Stadt und Deutschland zur selben Viertelstunde; der Strommix hinkt rund eine Stunde hinterher, deshalb mit eigener Uhrzeit.
 * Nachts (beide unter 1 %) entfällt der Satz.
 */
function SolarShareLine({ share }: { share: SolarShare | null }) {
  if (!share || share.timestamp === null || share.city === null || share.germany === null) {
    return null;
  }
  if (share.city.share < 0.01 && share.germany.share < 0.01) {
    return null;
  }

  return (
    <p className="mt-2 text-hero-muted" data-testid="solar-share">
      Sonne deckt <strong className="whitespace-nowrap text-white">{formatPercent(share.city.share)}</strong> des Verbrauchs in Schwabmünchen, in
      Deutschland <strong className="whitespace-nowrap text-white">{formatPercent(share.germany.share)}</strong> (Stand {clockTime(share.timestamp)} Uhr).
    </p>
  );
}

function Tile({ label, value, note }: { label: string; value: string; note?: string | undefined }) {
  // Subgrid: label, value and note share their rows across the tiles, so values line up even when a label wraps
  return (
    <div className="row-span-3 grid grid-rows-subgrid content-start gap-y-0 rounded-tile bg-hero-card px-4 py-3">
      <dt className="text-sm text-hero-muted">{label}</dt>
      <dd className="font-display text-xl font-semibold text-white tabular-nums">{value}</dd>
      {note ? <dd className="text-xs text-hero-muted tabular-nums">{note}</dd> : null}
    </div>
  );
}
