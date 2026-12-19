import { lazy, Suspense, useState } from 'react';
import type { ChargingStations, ChargingType } from '../../api/types';
import { formatNumber } from '../../lib/format';
import { PowerBadge, StationDetails } from './StationDetails';

const StationMap = lazy(() => import('./StationMap'));

type Filter = 'all' | ChargingType;

const FILTERS: { key: Filter; label: string }[] = [
  { key: 'all', label: 'Alle' },
  { key: 'normal', label: 'Normal' },
  { key: 'fast', label: 'Schnell' },
];

export function ChargingSection({ stations }: { stations: ChargingStations }) {
  const [filter, setFilter] = useState<Filter>('all');
  const [selected, setSelected] = useState<string | null>(null);
  const visible = stations.features.filter((station) => filter === 'all' || station.properties.type === filter);
  const points = visible.reduce((sum, station) => sum + station.properties.chargePoints, 0);

  return (
    <section id="ladesaeulen" aria-labelledby="charging-heading" className="card scroll-mt-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 id="charging-heading" className="text-h2 font-semibold">
            Ladesäulen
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
      </div>

      <div className="mt-5 grid grid-cols-[minmax(0,1fr)] gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div className="h-80 lg:h-[28rem]">
          <Suspense fallback={<div className="h-full rounded-tile bg-track" role="status">Karte wird geladen …</div>}>
            <StationMap stations={visible} selected={selected} onSelect={setSelected} />
          </Suspense>
        </div>
        <ul className="max-h-[28rem] space-y-2 overflow-y-auto pr-1" aria-label="Liste der Ladestandorte">
          {visible.map((station) => (
            <li key={station.id}>
              <button
                type="button"
                onClick={() => setSelected(station.id)}
                aria-pressed={selected === station.id}
                className={`w-full rounded-tile border p-3 text-left transition-colors ${selected === station.id ? 'border-normal' : 'border-line hover:border-muted'}`}
              >
                <span className="mb-1 flex items-start justify-between gap-2">
                  <PowerBadge station={station} />
                </span>
                <StationDetails station={station} />
              </button>
            </li>
          ))}
        </ul>
      </div>
    </section>
  );
}
