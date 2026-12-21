import { useState } from 'react';
import type { Comparison } from '../../api/types';
import { formatDate, formatNumber } from '../../lib/format';
import { ChartTable } from './ChartTable';

type Area = Comparison['areas'][number];

/** So viele Gemeinden zeigt die Karte, bevor man sie aufklappt */
const COLLAPSED_ROWS = 6;

interface RankedArea {
  area: Area;
  rank: number;
}

/**
 * Zugeklappt die ersten Plätze. Steht die eigene Stadt weiter hinten, nimmt sie mit ihrem echten Rang den letzten
 * sichtbaren Platz ein.
 */
function visibleRows(ranked: RankedArea[], expanded: boolean): RankedArea[] {
  if (expanded || ranked.length <= COLLAPSED_ROWS) {
    return ranked;
  }
  const top = ranked.slice(0, COLLAPSED_ROWS);
  const own = ranked.find((row) => row.area.own);
  if (own === undefined || top.includes(own)) {
    return top;
  }

  return [...top.slice(0, COLLAPSED_ROWS - 1), own];
}

function Row({ area, rank, largest }: { area: Area; rank: number | null; largest: number }) {
  return (
    <>
      <div className="flex items-baseline justify-between gap-2 sm:gap-3">
        <span className="flex min-w-0 items-baseline gap-1.5 sm:gap-2">
          {rank === null ? null : <span className="shrink-0 tabular-nums text-muted sm:min-w-6">{rank}.</span>}
          {/* Lange Namen (Oberottmarshausen) trennen bei 320 px, statt den Wert umzubrechen */}
          <span className={`min-w-0 break-words hyphens-auto ${area.own ? 'font-bold' : ''}`}>{area.name}</span>
        </span>
        <span className={`shrink-0 whitespace-nowrap tabular-nums ${area.own ? 'font-bold' : ''}`}>
          {formatNumber(area.kwpPerCapita, 2)} kWp
        </span>
      </div>
      <div className="mt-1 h-3 rounded-sm bg-track" aria-hidden="true">
        <div
          className={`h-3 rounded-sm ${area.own ? 'bg-sun' : 'bg-bar'}`}
          data-testid="comparison-bar"
          style={{ width: `${largest > 0 ? (area.kwpPerCapita / largest) * 100 : 0}%` }}
        />
      </div>
    </>
  );
}

/**
 * Installierte Solarleistung je Einwohner: die Stadt in der Rangliste der Nachbargemeinden, darunter der Landkreis als
 * Bezugswert ohne Rang. Die eigene Stadt ist an Farbe, fettem Namen und aria-current zu erkennen. Mit weniger als zwei
 * Gebieten gibt es nichts zu vergleichen.
 */
export function ComparisonCard({ data }: { data: Comparison }) {
  const [expanded, setExpanded] = useState(false);
  if (data.areas.length < 2) {
    return null;
  }

  const areas = [...data.areas].sort((a, b) => b.kwpPerCapita - a.kwpPerCapita);
  const largest = Math.max(...areas.map((area) => area.kwpPerCapita));
  const ranked = areas.filter((area) => !area.district).map((area, index) => ({ area, rank: index + 1 }));
  const districts = areas.filter((area) => area.district);
  const rows = visibleRows(ranked, expanded);

  return (
    <section aria-labelledby="comparison-heading" className="card">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="comparison-heading" className="text-h2 font-semibold">
          Sonnenstrom pro Kopf
        </h2>
        <a className="text-sm text-muted underline" href="/methodik#vergleich">
          So rechnen wir
        </a>
      </div>
      <ul id="comparison-rows" className="mt-4 space-y-3" data-testid="comparison-rows">
        {rows.map(({ area, rank }) => (
          <li key={area.name} aria-current={area.own ? 'true' : undefined}>
            <Row area={area} rank={rank} largest={largest} />
          </li>
        ))}
      </ul>
      {ranked.length > COLLAPSED_ROWS ? (
        <button
          type="button"
          aria-expanded={expanded}
          aria-controls="comparison-rows"
          onClick={() => setExpanded(!expanded)}
          className="mt-4 min-h-11 w-full rounded-full border border-line px-4 text-sm font-semibold sm:w-auto"
        >
          {expanded ? 'Weniger zeigen' : `Alle ${ranked.length} Gemeinden zeigen`}
        </button>
      ) : null}
      {districts.length > 0 ? (
        <ul className="mt-4 space-y-3 border-t border-line pt-4" data-testid="comparison-districts" aria-label="Zum Vergleich">
          {districts.map((area) => (
            <li key={area.name}>
              <Row area={area} rank={null} largest={largest} />
            </li>
          ))}
        </ul>
      ) : null}
      <p className="mt-4 text-sm text-muted" data-testid="comparison-note">
        Installierte Solarleistung laut Marktstammdatenregister
        {data.importedAt === null ? '' : ` (Stand ${formatDate(data.importedAt)})`} je Einwohner (Stand {formatDate(data.populationDate)},{' '}
        {data.populationSource}).{districts.length > 0 ? ' Der Landkreis enthält alle genannten Gemeinden.' : ''}
      </p>
      <ChartTable
        caption="Installierte Solarleistung je Einwohner"
        head={['Gebiet', 'kWp je Einwohner', 'Solarleistung (kWp)', 'Einwohner']}
        rows={areas.map((area) => [area.name, formatNumber(area.kwpPerCapita, 2), formatNumber(area.kwp), formatNumber(area.population)])}
      />
    </section>
  );
}
