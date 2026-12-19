import type { ChargingStations } from '../../api/types';
import { formatNumber } from '../../lib/format';
import { chargingFigures } from './chargingFigures';

/** Kurzfassung auf dem Dashboard; Karte und Liste stehen auf /ladesaeulen. Die id hält alte Links auf /#ladesaeulen am Leben. */
export function ChargingTeaser({ stations }: { stations: ChargingStations }) {
  const figures = chargingFigures(stations);

  return (
    <section id="ladesaeulen" aria-labelledby="charging-heading" className="card scroll-mt-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 id="charging-heading" className="text-h2 font-semibold">
            Ladesäulen
          </h2>
          <p className="mt-1 text-sm text-muted">
            {formatNumber(figures.stations)} Standorte mit {formatNumber(figures.chargePoints)} Ladepunkten im Umkreis von 5 km,
            davon {formatNumber(figures.fastChargePoints)} Schnellladepunkte.
          </p>
        </div>
        <a href="/ladesaeulen" className="inline-flex min-h-11 items-center rounded-full bg-btn px-5 font-semibold text-btn-text">
          Karte und Liste ansehen
        </a>
      </div>
    </section>
  );
}
