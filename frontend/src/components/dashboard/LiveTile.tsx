import type { Consumption, LiveData } from '../../api/types';
import { clockTime, formatEnergy, formatNumber, formatPercent } from '../../lib/format';

/**
 * Überschrift und Erklärsatz stehen sofort (LCP), Zahl und Kacheln kommen mit den Daten.
 * live = null: Daten laden noch; error: Laden fehlgeschlagen.
 * Solange Daten laden, halten unsichtbare Beispielwerte in den Kacheln Breite und Höhe frei. „Jetzt grün laden“ steht nur im
 * Hinweisband darunter (GreenHint).
 */
export function LiveTile({
  live,
  consumption = null,
  error = false,
}: {
  live: LiveData | null;
  consumption?: Consumption | null;
  error?: boolean;
}) {
  const delta = live && live.yesterdayKwh > 0 ? (live.todayKwhForecast - live.yesterdayKwh) / live.yesterdayKwh : null;
  const value = (format: (data: LiveData) => string): string => (live ? format(live) : '–');
  const loading = live === null && !error;
  // In schmalen Kacheln bricht „21,0 MWh“ um; der Platzhalter braucht dieselbe Breite, sonst wächst die Kachel später
  const reservedEnergy = loading ? '00,0 MWh' : undefined;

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
      {error ? (
        <p role="alert" className="mt-4 text-hero-muted">
          Die Live-Schätzung konnte nicht geladen werden.
        </p>
      ) : null}
      <p className="mt-4 max-w-xl text-hero-muted">
        Geschätzt aus allen Solaranlagen der Stadt im Marktstammdatenregister und der aktuellen Sonneneinstrahlung.{' '}
        <a href="/methodik" className="underline hover:text-white">
          So rechnen wir
        </a>
      </p>
      <dl className="mt-6 grid grid-cols-2 gap-3 md:grid-cols-4 lg:grid-cols-2">
        <Tile label="Heute bisher" value={value((data) => formatEnergy(data.todayKwhSoFar))} reservedValue={reservedEnergy} />
        <Tile
          label="Prognose heute"
          value={value((data) => formatEnergy(data.todayKwhForecast))}
          reservedValue={reservedEnergy}
          note={delta === null ? undefined : `${delta >= 0 ? '+' : '−'}${formatNumber(Math.abs(delta) * 100)} % zu gestern`}
          reservedNote={loading ? '+00 % zu gestern' : undefined}
        />
        <Tile label="Gestern" value={value((data) => formatEnergy(data.yesterdayKwh))} reservedValue={reservedEnergy} />
        <Tile
          label="Eigenversorgung heute"
          value={consumption?.shareToday != null ? formatPercent(consumption.shareToday) : '–'}
        />
      </dl>
    </section>
  );
}

function Tile({
  label,
  value,
  note,
  reservedValue,
  reservedNote,
}: {
  label: string;
  value: string;
  note?: string | undefined;
  /** Unsichtbarer Beispielwert hinter dem Strich, solange die Daten laden */
  reservedValue?: string | undefined;
  /** Unsichtbare Beispielzeile, solange die Daten laden */
  reservedNote?: string | undefined;
}) {
  // Subgrid: label, value and note share their rows across the tiles, so values line up even when a label wraps
  return (
    <div className="row-span-3 grid grid-rows-subgrid content-start gap-y-0 rounded-tile bg-hero-card px-4 py-3">
      <dt className="text-sm text-hero-muted">{label}</dt>
      <dd className="font-display text-xl font-semibold whitespace-nowrap text-white tabular-nums">
        {reservedValue ? (
          // Der Strich liegt über dem Beispielwert und braucht selbst keine Breite
          <span className="relative block">
            <span aria-hidden="true" className="invisible">
              {reservedValue}
            </span>
            <span className="absolute top-0 left-0">{value}</span>
          </span>
        ) : (
          value
        )}
      </dd>
      {note ? (
        <dd className="text-xs text-hero-muted tabular-nums">{note}</dd>
      ) : reservedNote ? (
        <dd aria-hidden="true" className="invisible text-xs tabular-nums">
          {reservedNote}
        </dd>
      ) : null}
    </div>
  );
}
