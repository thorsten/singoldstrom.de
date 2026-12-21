import { lazy, Suspense } from 'react';
import type { Balcony, EegExpiry, StorageDetails, OrientationData, Comparison, HeatPump, Hydro, BestTimes, Buildout, Generation, GridForecast, Market, Meta, Municipal, Records, Segments, SolarShare, Summary } from '../api/types';
import { ComparisonCard } from '../components/dashboard/ComparisonCard';
import { CityMixCard } from '../components/dashboard/CityMixCard';
import { BestTimesCard } from '../components/dashboard/BestTimesCard';
import { GreenHint } from '../components/dashboard/GreenHint';
import { HeatPumpCard } from '../components/dashboard/HeatPumpCard';
import { HydroCard } from '../components/dashboard/HydroCard';
import { KpiRow, placeholderKpis, SUMMARY_KPI_LABELS, summaryKpis } from '../components/dashboard/KpiRow';
import { LiveTile } from '../components/dashboard/LiveTile';
import { RecordHint } from '../components/dashboard/RecordHint';
import { ReviewTeaser } from '../components/dashboard/ReviewTeaser';
import { MunicipalSection } from '../components/dashboard/MunicipalSection';
import { Placeholder } from '../components/dashboard/Placeholder';
import { SegmentTable } from '../components/dashboard/SegmentTable';
import { StaleBanner } from '../components/dashboard/StaleBanner';
import { useApi } from '../hooks/useApi';

// Recharts ist groß: Charts erst nachladen, damit Live-Zahl und KPIs sofort stehen
const DayChart = lazy(() => import('../components/dashboard/DayChart').then((module) => ({ default: module.DayChart })));
const BuildoutChart = lazy(() => import('../components/dashboard/BuildoutChart').then((module) => ({ default: module.BuildoutChart })));
const BalconyCard = lazy(() => import('../components/dashboard/BalconyCard').then((module) => ({ default: module.BalconyCard })));
const MarketCard = lazy(() => import('../components/dashboard/MarketCard').then((module) => ({ default: module.MarketCard })));

const EegExpiryCard = lazy(() => import('../components/dashboard/EegExpiryCard').then((module) => ({ default: module.EegExpiryCard })));
const StorageCard = lazy(() => import('../components/dashboard/StorageCard').then((module) => ({ default: module.StorageCard })));
const OrientationCard = lazy(() => import('../components/dashboard/OrientationCard').then((module) => ({ default: module.OrientationCard })));

/** Live-Daten alle 5 Minuten neu laden */
export const POLL_MS = 5 * 60 * 1000;

export function HomePage() {
  const summary = useApi<Summary>('/api/summary', POLL_MS);
  const solarShare = useApi<SolarShare>('/api/solar-share', POLL_MS);
  const generation = useApi<Generation>('/api/generation', POLL_MS);
  const forecast = useApi<GridForecast>('/api/grid/forecast', POLL_MS);
  const buildout = useApi<Buildout>('/api/buildout');
  const segments = useApi<Segments>('/api/segments');
  const bestTimes = useApi<BestTimes>('/api/best-times', POLL_MS);
  const market = useApi<Market>('/api/market', POLL_MS);
  const meta = useApi<Meta>('/api/meta');
  const municipal = useApi<Municipal>('/api/municipal');
  const records = useApi<Records>('/api/records');
  const balcony = useApi<Balcony>('/api/balcony');
  const heatPump = useApi<HeatPump>('/api/heat-pump', POLL_MS);
  const hydro = useApi<Hydro>('/api/hydro');
  const comparison = useApi<Comparison>('/api/comparison');
  const eegExpiry = useApi<EegExpiry>('/api/eeg-expiry');
  const orientation = useApi<OrientationData>('/api/orientation');
  const storage = useApi<StorageDetails>('/api/storage');
  const showEegExpiry = eegExpiry.status === 'ok' && eegExpiry.data.years.length > 0;
  const showOrientation = orientation.status === 'ok' && orientation.data.totalKwp > 0;

  return (
    <>
      <div className="bg-hero pb-20 pt-6">
        {summary.status === 'ok' && summary.data.dataStatus.stale ? <StaleBanner problems={summary.data.dataStatus.problems} /> : null}
        <div className="container-page grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] lg:items-center">
          <LiveTile
            live={summary.status === 'ok' ? summary.data.live : null}
            consumption={summary.status === 'ok' ? summary.data.consumption : null}
            equivalents={meta.status === 'ok' ? meta.data.equivalents : undefined}
            co2={meta.status === 'ok' ? meta.data.co2 : null}
            solarShare={solarShare.status === 'ok' ? solarShare.data : null}
            solarSharePending={solarShare.status === 'loading'}
            metaPending={meta.status === 'loading'}
            error={summary.status === 'error'}
          />
          {generation.status === 'ok' ? (
            <Suspense fallback={<Placeholder state="loading" label="Tagesverlauf" dark />}>
              <DayChart generation={generation.data} forecast={forecast.status === 'ok' ? forecast.data : null} />
            </Suspense>
          ) : (
            <Placeholder state={generation.status} label="Tagesverlauf" dark />
          )}
        </div>
      </div>

      <KpiRow kpis={summary.status === 'ok' ? summaryKpis(summary.data) : placeholderKpis(SUMMARY_KPI_LABELS)} />
      {summary.status === 'ok' && summary.data.live.greenCharging ? <GreenHint /> : null}
      {records.status === 'ok' ? <RecordHint records={records.data} /> : null}
      <ReviewTeaser />
      {hydro.status === 'ok' && hydro.data.units > 0 ? (
        <div className="container-page mt-8">
          <HydroCard data={hydro.data} />
        </div>
      ) : null}

      <div id="beste-zeit" className="container-page mt-8 scroll-mt-6">
        {bestTimes.status === 'ok' ? (
          <BestTimesCard bestTimes={bestTimes.data} />
        ) : (
          <Placeholder state={bestTimes.status} label="Beste Zeit für Strom" />
        )}
      </div>

      <div className="container-page mt-8">
        {market.status === 'ok' ? (
          <Suspense fallback={<Placeholder state="loading" label="Sonnenstrom am Strommarkt" />}>
            <MarketCard market={market.data} />
          </Suspense>
        ) : (
          <Placeholder state={market.status} label="Sonnenstrom am Strommarkt" />
        )}
      </div>

      <div className="container-page mt-8 grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        {buildout.status === 'ok' && summary.status === 'ok' ? (
          <Suspense fallback={<Placeholder state="loading" label="Ausbau" />}>
            <BuildoutChart years={buildout.data.years} currentYear={summary.data.year} latestChanges={buildout.data.latestChanges} />
          </Suspense>
        ) : (
          <Placeholder state={buildout.status === 'error' ? 'error' : 'loading'} label="Ausbau" />
        )}
        <div className="space-y-8">
          {segments.status === 'ok' ? (
            <SegmentTable segments={segments.data} />
          ) : (
            <Placeholder state={segments.status} label="Nutzungsbereiche" />
          )}
          {balcony.status === 'ok' ? (
            <Suspense fallback={<Placeholder state="loading" label="Balkonkraftwerke" />}>
              <BalconyCard data={balcony.data} />
            </Suspense>
          ) : null}
        </div>
      </div>

      {storage.status === 'ok' && storage.data.years.length > 0 ? (
        <div className="container-page mt-8">
          <Suspense fallback={<Placeholder state="loading" label="Batteriespeicher im Detail" />}>
            <StorageCard data={storage.data} />
          </Suspense>
        </div>
      ) : null}

      {showOrientation || showEegExpiry ? (
        <div className="container-page mt-8 grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-2">
          {showOrientation ? (
            <Suspense fallback={<Placeholder state="loading" label="Ausrichtung der Anlagen" />}>
              <OrientationCard data={orientation.data} />
            </Suspense>
          ) : null}
          {showEegExpiry ? (
            <Suspense fallback={<Placeholder state="loading" label="Ende der EEG-Förderung" />}>
              <EegExpiryCard data={eegExpiry.data} />
            </Suspense>
          ) : null}
        </div>
      ) : null}

      {comparison.status === 'ok' && comparison.data.areas.length > 1 ? (
        <div className="container-page mt-8">
          <ComparisonCard data={comparison.data} />
        </div>
      ) : null}

      {municipal.status === 'ok' && municipal.data.units.length > 0 ? (
        <div className="container-page mt-8">
          <MunicipalSection data={municipal.data} />
        </div>
      ) : null}
      <CityMixCard />
      {/* Wärmepumpen-Wetter steht das ganze Jahr am Ende (Entscheidung des Betreibers) */}
      {heatPump.status === 'ok' ? (
        <div className="container-page mt-8">
          <HeatPumpCard data={heatPump.data} />
        </div>
      ) : null}
    </>
  );
}
