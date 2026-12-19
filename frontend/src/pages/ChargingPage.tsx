import type { ChargingStations } from '../api/types';
import { ChargingSection } from '../components/charging/ChargingSection';
import { chargingFigures } from '../components/charging/chargingFigures';
import { KpiRow } from '../components/dashboard/KpiRow';
import { Placeholder } from '../components/dashboard/Placeholder';
import { useApi } from '../hooks/useApi';
import { formatNumber, formatPercent } from '../lib/format';

/** Eigene Seite für die öffentlichen Ladesäulen im Umkreis (ohne Live-Belegung) */
export function ChargingPage() {
  const stations = useApi<ChargingStations>('/api/charging-stations');
  const figures = stations.status === 'ok' ? chargingFigures(stations.data) : null;

  return (
    <>
      <div className="bg-hero pb-20 pt-6 text-white">
        <div className="container-page">
          <h1 className="font-display text-4xl font-semibold sm:text-5xl">Ladesäulen in Schwabmünchen</h1>
          <p className="mt-3 max-w-2xl text-hero-muted">
            Alle öffentlichen Ladepunkte im Umkreis von 5 km um die Stadtmitte, laut Ladesäulenregister der Bundesnetzagentur.
          </p>
        </div>
      </div>

      {figures ? (
        <KpiRow
          kpis={[
            { label: 'Standorte', value: formatNumber(figures.stations), delta: 'im Umkreis von 5 km' },
            { label: 'Ladepunkte', value: formatNumber(figures.chargePoints), delta: 'an allen Standorten' },
            {
              label: 'Schnellladepunkte',
              value: formatNumber(figures.fastChargePoints),
              delta: `${formatPercent(figures.chargePoints > 0 ? figures.fastChargePoints / figures.chargePoints : 0)} aller Ladepunkte`,
            },
          ]}
        />
      ) : null}

      <div className={`container-page ${figures ? 'mt-8' : '-mt-10'}`}>
        {stations.status === 'ok' ? <ChargingSection stations={stations.data} /> : <Placeholder state={stations.status} label="Ladesäulen" />}
      </div>

      <div className="container-page mt-8">
        <p className="rounded-card bg-hint px-6 py-4 text-hint-text">
          <strong className="font-semibold">Grün laden:</strong> Wann der Strom im Netz besonders sauber und günstig ist, zeigt{' '}
          <a href="/#beste-zeit" className="font-semibold underline">
            Beste Zeit für Strom
          </a>
          .
        </p>
      </div>
    </>
  );
}
