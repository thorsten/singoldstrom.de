import { lazy, Suspense, useState } from 'react';
import type { ChargingLive, ChargingStations, ChargingType, ChargingUsageStation } from '../../api/types';
import { formatNumber } from '../../lib/format';
import { isLiveStale, isStationStale } from './liveStatus';
import { PowerBadge, StationDetails } from './StationDetails';

const StationMap = lazy(() => import('./StationMap'));

type Filter = 'all' | ChargingType;

const FILTERS: { key: Filter; label: string }[] = [
  { key: 'all', label: 'Alle' },
  { key: 'normal', label: 'Normal' },
  { key: 'fast', label: 'Schnell' },
];

/** Mindestens ein Ladepunkt frei, und der Standort war im letzten halbstündigen Abruf noch dabei */
function isFreeNow(live: ChargingLive | null, now: Date): boolean {
  return live !== null && !isStationStale(live, now) && live.available > 0;
}

export function ChargingSection({
  stations,
  usage = {},
  now = new Date(),
}: {
  stations: ChargingStations;
  /** Mittlere Auslastung je Register-Standort (externalId) */
  usage?: Record<string, ChargingUsageStation>;
  now?: Date;
}) {
  const [filter, setFilter] = useState<Filter>('all');
  const [freeOnly, setFreeOnly] = useState(false);
  const [selected, setSelected] = useState<string | null>(null);
  const stale = isLiveStale(stations.liveSource, now);
  // Ein veralteter Stand darf nicht filtern
  const onlyFree = freeOnly && !stale;
  const visible = stations.features.filter(
    (station) =>
      (filter === 'all' || station.properties.type === filter) && (!onlyFree || isFreeNow(station.properties.live, now)),
  );
  const { totals } = stations;
  const points = visible.reduce((sum, station) => sum + station.properties.chargePoints, 0);

  return (
    <section aria-labelledby="charging-map-heading" className="card">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 id="charging-map-heading" className="text-h2 font-semibold">
            Karte und Liste
          </h2>
          <p className="text-sm text-muted" aria-live="polite">
            {formatNumber(visible.length)} Standorte mit {formatNumber(points)} Ladepunkten im Umkreis von 5 km
          </p>
        </div>
        <div role="group" aria-label="Ladeart filtern" className="flex w-full gap-1 rounded-full bg-track p-1 sm:w-auto">
          {FILTERS.map((item) => (
            <button
              key={item.key}
              type="button"
              aria-pressed={filter === item.key}
              onClick={() => setFilter(item.key)}
              className={`min-h-11 flex-auto rounded-full px-3 py-1 text-sm leading-tight font-semibold sm:flex-none sm:px-4 ${filter === item.key ? 'bg-btn text-btn-text' : 'text-muted hover:text-text'}`}
            >
              {item.label}
            </button>
          ))}
        </div>
        <button
          type="button"
          aria-pressed={onlyFree}
          disabled={stale}
          onClick={() => setFreeOnly(!freeOnly)}
          className={`min-h-11 rounded-full px-4 py-1 text-sm leading-tight font-semibold disabled:cursor-not-allowed disabled:opacity-50 ${onlyFree ? 'bg-btn text-btn-text' : 'bg-track text-muted hover:text-text'}`}
        >
          jetzt frei
        </button>
      </div>

      {stale ? (
        <p role="status" className="mt-3 rounded-card bg-hint px-4 py-2 text-hint-text">
          {stations.liveSource.fetchedAt === null ? 'Live-Status derzeit nicht verfügbar' : 'Live-Status veraltet'}
        </p>
      ) : null}

      <div className="mt-5 grid grid-cols-[minmax(0,1fr)] gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div className="h-96 lg:h-[36rem]">
          <Suspense fallback={<div className="h-full rounded-tile bg-track" role="status">Karte wird geladen …</div>}>
            <StationMap stations={visible} usage={usage} selected={selected} onSelect={setSelected} stale={stale} now={now} />
          </Suspense>
        </div>
        <ul className="max-h-[36rem] space-y-2 overflow-y-auto pr-1" aria-label="Liste der Ladestandorte">
          {visible.map((station) => (
            <li
              key={station.id}
              className={`relative rounded-tile border p-3 transition-colors ${selected === station.id ? 'border-normal' : 'border-line hover:border-muted'}`}
            >
              {/* Nur Inline-Inhalt im Button; ::after legt die Klickfläche über den ganzen Eintrag */}
              <button
                type="button"
                onClick={() => setSelected(station.id)}
                aria-pressed={selected === station.id}
                className="mb-1 flex w-full flex-col items-start gap-1 text-left text-sm font-semibold after:absolute after:inset-0 after:rounded-tile"
              >
                <PowerBadge station={station} />
                <span>{station.properties.operator}</span>
              </button>
              <StationDetails station={station} live={{ stale, now }} heading="none" usage={usage[station.id]} />
            </li>
          ))}
        </ul>
      </div>

      <p className="mt-4 text-sm text-muted">
        Live-Status für {formatNumber(totals.chargePoints - totals.withoutLive)} von {formatNumber(totals.chargePoints)} Ladepunkten. Quelle: MobiData BW.{' '}
        <a href="/methodik#ladesaeulen" className="underline">
          Wie der Live-Status entsteht
        </a>
      </p>
    </section>
  );
}
