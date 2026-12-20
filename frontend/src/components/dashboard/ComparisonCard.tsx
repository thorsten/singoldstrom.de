import type { Comparison } from '../../api/types';
import { formatDate, formatNumber } from '../../lib/format';
import { ChartTable } from './ChartTable';

const TOWNS: Record<number, string> = { 1: 'die Stadt', 2: 'die beiden Städte', 3: 'die drei Städte' };

/** Ein Landkreis ist kein Nachbar, sondern die Summe über seine Gemeinden */
function isDistrict(area: Comparison['areas'][number]): boolean {
  return area.name.startsWith('Landkreis');
}

/**
 * Installierte Solarleistung je Einwohner: die Stadt neben den Nachbarstädten und dem Landkreis. Die eigene Stadt ist
 * an Farbe, fettem Namen und aria-current zu erkennen. Mit weniger als zwei Gebieten gibt es nichts zu vergleichen.
 */
export function ComparisonCard({ data }: { data: Comparison }) {
  if (data.areas.length < 2) {
    return null;
  }

  const areas = [...data.areas].sort((a, b) => b.kwpPerCapita - a.kwpPerCapita);
  const largest = Math.max(...areas.map((area) => area.kwpPerCapita));
  const hasDistrict = areas.some(isDistrict);
  const towns = areas.filter((area) => !isDistrict(area)).length;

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
      <ul className="mt-4 space-y-3" data-testid="comparison-rows">
        {areas.map((area) => (
          <li key={area.name} aria-current={area.own ? 'true' : undefined}>
            <div className="flex items-baseline justify-between gap-3">
              <span className={area.own ? 'font-bold' : undefined}>{area.name}</span>
              <span className={`tabular-nums ${area.own ? 'font-bold' : ''}`}>{formatNumber(area.kwpPerCapita, 2)} kWp</span>
            </div>
            <div className="mt-1 h-3 rounded-sm bg-track" aria-hidden="true">
              <div
                className={`h-3 rounded-sm ${area.own ? 'bg-sun' : 'bg-bar'}`}
                data-testid="comparison-bar"
                style={{ width: `${largest > 0 ? (area.kwpPerCapita / largest) * 100 : 0}%` }}
              />
            </div>
          </li>
        ))}
      </ul>
      <p className="mt-4 text-sm text-muted" data-testid="comparison-note">
        Installierte Solarleistung laut Marktstammdatenregister
        {data.importedAt === null ? '' : ` (Stand ${formatDate(data.importedAt)})`} je Einwohner (Stand {formatDate(data.populationDate)},{' '}
        {data.populationSource}).{hasDistrict ? ` Der Landkreis enthält ${TOWNS[towns] ?? 'die genannten Städte'}.` : ''}
      </p>
      <ChartTable
        caption="Installierte Solarleistung je Einwohner"
        head={['Gebiet', 'kWp je Einwohner', 'Solarleistung (kWp)', 'Einwohner']}
        rows={areas.map((area) => [area.name, formatNumber(area.kwpPerCapita, 2), formatNumber(area.kwp), formatNumber(area.population)])}
      />
    </section>
  );
}
