import { lazy, Suspense } from 'react';
import type { Buildout, ChargingStations, ChargingUsage, EvShare } from '../api/types';
import { ChargingSection } from '../components/charging/ChargingSection';
import { chargingFigures } from '../components/charging/chargingFigures';
import { KpiRow, placeholderKpis } from '../components/dashboard/KpiRow';
import { Placeholder } from '../components/dashboard/Placeholder';
import { useApi } from '../hooks/useApi';
import { formatNumber, formatPercent } from '../lib/format';

// Recharts erst nachladen, damit Kennzahlen und Liste sofort stehen
const EvShareCard = lazy(() => import('../components/charging/EvShareCard').then((module) => ({ default: module.EvShareCard })));
const ChargePointsCard = lazy(() =>
  import('../components/charging/ChargePointsCard').then((module) => ({ default: module.ChargePointsCard })),
);

const ChargingUsageCard = lazy(() =>
  import('../components/charging/ChargingUsageCard').then((module) => ({ default: module.ChargingUsageCard })),
);

const KPI_LABELS = ['Standorte', 'Ladepunkte', 'Schnellladepunkte'] as const;
/** Höhe von „Karte und Liste“ mit Kopf, Karte (h-96 bzw. 36rem) und Fußzeile; mobil kommt die Liste noch dazu */
const SECTION_MIN_HEIGHT = 'min-h-[40rem] lg:min-h-[47rem]';

/** Eigene Seite für die öffentlichen Ladesäulen im Umkreis, mit Live-Status, wo die Betreiber ihn liefern */
export function ChargingPage() {
  // Alle 5 Minuten neu laden: sonst zeigt ein offener Tab den Live-Status vom Öffnen weiter an
  const stations = useApi<ChargingStations>('/api/charging-stations', 5 * 60_000, { pauseWhenHidden: true });
  const figures = stations.status === 'ok' ? chargingFigures(stations.data) : null;
  // Ohne Auswertung (Fehler, noch am Laden) bleibt die Karte weg; Karte und Liste hängen nicht daran
  const usage = useApi<ChargingUsage>('/api/charging-usage');
  const evShare = useApi<EvShare>('/api/ev-share');
  const buildout = useApi<Buildout>('/api/buildout');

  return (
    <>
      <div className="bg-hero pb-20 pt-6 text-white">
        <div className="container-page">
          <h1 className="font-display text-4xl font-semibold sm:text-5xl">Ladesäulen in Schwabmünchen</h1>
          <p className="mt-3 max-w-2xl text-hero-muted">
            Alle öffentlichen Ladepunkte im Umkreis von 5 km um die Stadtmitte, laut Ladesäulenregister der Bundesnetzagentur, mit
            Live-Status aus MobiData BW, wo die Betreiber ihn liefern.
          </p>
        </div>
      </div>

      {/* Die Kennzahlen stehen sofort als Platzhalter in Endgröße, damit Karte und Liste nicht nach unten rutschen */}
      <KpiRow
        kpis={
          figures
            ? [
                { label: KPI_LABELS[0], value: formatNumber(figures.stations), delta: 'im Umkreis von 5 km' },
                { label: KPI_LABELS[1], value: formatNumber(figures.chargePoints), delta: 'an allen Standorten' },
                {
                  label: KPI_LABELS[2],
                  value: formatNumber(figures.fastChargePoints),
                  delta: `${formatPercent(figures.chargePoints > 0 ? figures.fastChargePoints / figures.chargePoints : 0)} aller Ladepunkte`,
                },
              ]
            : placeholderKpis(KPI_LABELS)
        }
      />

      <div className="container-page mt-8">
        {stations.status === 'ok' ? (
          <ChargingSection stations={stations.data} usage={usage.status === 'ok' ? usage.data.stations : {}} />
        ) : (
          <Placeholder state={stations.status} label="Ladesäulen" minHeight={SECTION_MIN_HEIGHT} />
        )}
      </div>

      {usage.status === 'ok' ? (
        <div className="container-page mt-8">
          <Suspense fallback={<Placeholder state="loading" label="Auslastung" />}>
            <ChargingUsageCard usage={usage.data} />
          </Suspense>
        </div>
      ) : null}

      {evShare.status === 'ok' || buildout.status === 'ok' ? (
        <div className="container-page mt-8 grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-2">
          {evShare.status === 'ok' ? (
            <Suspense fallback={<Placeholder state="loading" label="E-Autos" />}>
              <EvShareCard data={evShare.data} />
            </Suspense>
          ) : null}
          {buildout.status === 'ok' ? (
            <Suspense fallback={<Placeholder state="loading" label="Ladepunkte im Zeitverlauf" />}>
              <ChargePointsCard years={buildout.data.years} />
            </Suspense>
          ) : null}
        </div>
      ) : null}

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
