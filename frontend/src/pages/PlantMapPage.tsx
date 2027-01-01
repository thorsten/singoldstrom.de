import { lazy, Suspense } from 'react';
import type { ChargingStations, Plants } from '../api/types';
import { Placeholder } from '../components/dashboard/Placeholder';
import { PlantDetails } from '../components/plants/PlantDetails';
import { type Layer, LAYERS, layerColor } from '../components/plants/plantLayers';
import { useApi } from '../hooks/useApi';
import { useQueryParam } from '../hooks/useQueryParam';
import { useThemeColors } from '../hooks/useThemeColors';
import { formatEnergy, formatNumber, formatPeak, formatPower } from '../lib/format';

const PlantMap = lazy(() => import('../components/plants/PlantMap'));

export function PlantMapPage() {
  const plants = useApi<Plants>('/api/plants');
  const stations = useApi<ChargingStations>('/api/charging-stations');

  return (
    <>
      <div className="bg-hero pb-16 pt-6 text-white">
        <div className="container-page">
          <h1 className="font-display text-4xl font-semibold sm:text-5xl">Anlagenkarte</h1>
          <p className="mt-3 max-w-2xl text-hero-muted">
            Große Solaranlagen von Unternehmen und Stadt, Freiflächenanlagen, Wasserkraft, Kraft-Wärme-Kopplung
            (erneuerbar und mit Erdgas), Windkraft, Batteriespeicher und Ladesäulen in Schwabmünchen.
          </p>
        </div>
      </div>
      <div className="container-page -mt-10 space-y-8">
        {plants.status === 'ok' ? (
          <PlantMapContent plants={plants.data} stations={stations.status === 'ok' ? stations.data : null} />
        ) : plants.status === 'error' ? (
          <p role="alert" className="card">
            Die Anlagenkarte konnte nicht geladen werden.
          </p>
        ) : (
          <Placeholder state="loading" label="Anlagenkarte" />
        )}
      </div>
    </>
  );
}

function PlantMapContent({ plants, stations }: { plants: Plants; stations: ChargingStations | null }) {
  const colors = useThemeColors();
  // `?ebenen=wasserkraft,wind`: nur diese Ebenen; ohne Parameter alle
  const [layerParam, setLayerParam] = useQueryParam('ebenen');
  const active = new Set<Layer>(
    layerParam === null ? LAYERS.map((layer) => layer.key) : LAYERS.filter((layer) => layerParam.split(',').includes(layer.param)).map((layer) => layer.key),
  );
  const visible = plants.features.filter((plant) => active.has(plant.properties.kind));
  // Nur das Ladesäulenregister: Standorte aus den Live-Daten gehören auf /ladesaeulen
  const registerStations = stations ? stations.features.filter((station) => station.properties.origin === 'register') : [];
  const visibleStations = active.has('charging') ? registerStations : [];
  const count = (layer: Layer): number =>
    layer === 'charging' ? registerStations.length : plants.features.filter((plant) => plant.properties.kind === layer).length;
  const toggle = (layer: Layer): void => {
    const next = LAYERS.filter((item) => (item.key === layer ? !active.has(layer) : active.has(item.key))).map((item) => item.param);
    setLayerParam(next.length === LAYERS.length ? null : next.join(','));
  };
  const { pv, storage, hydro, generation } = plants.aggregate;

  return (
    <section aria-labelledby="plant-map-heading" className="card">
      <h2 id="plant-map-heading" className="text-h2 font-semibold">
        Karte und Liste
      </h2>
      <fieldset className="mt-4">
        <legend className="sr-only">Ebenen</legend>
        <div className="flex flex-wrap gap-2">
          {LAYERS.map((layer) => (
            <label key={layer.key} className="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full bg-track px-3 text-sm">
              <input type="checkbox" checked={active.has(layer.key)} onChange={() => toggle(layer.key)} className="h-4 w-4 accent-[var(--sg-btn)]" />
              <span aria-hidden="true" className="inline-block h-3 w-3 rounded-full" style={{ backgroundColor: layerColor(layer.key, colors) }} />
              {layer.label} ({formatNumber(count(layer.key))})
            </label>
          ))}
        </div>
      </fieldset>

      <div className="mt-5 grid grid-cols-[minmax(0,1fr)] gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div className="h-96 lg:h-[36rem]">
          <Suspense fallback={<div className="h-full rounded-tile bg-track" role="status">Karte wird geladen …</div>}>
            <PlantMap plants={visible} stations={visibleStations} />
          </Suspense>
        </div>
        <ul className="max-h-[36rem] space-y-2 overflow-y-auto pr-1" aria-label="Einzeln gezeigte Anlagen">
          {visible.map((plant) => (
            <li key={plant.id} className="rounded-tile bg-track p-3">
              <PlantDetails plant={plant} />
            </li>
          ))}
        </ul>
      </div>

      <p className="mt-5">
        Zusammengefasst für das ganze Stadtgebiet: {formatNumber(pv.units)} weitere Solaranlagen mit {formatPeak(pv.kw)},{' '}
        {formatNumber(storage.units)} Batteriespeicher mit {formatEnergy(storage.kwh)}
        {generation.units > 0 ? ', ' : ' und '}
        {formatNumber(hydro.units)} Wasserkraftanlagen mit {formatPower(hydro.kw)}
        {generation.units > 0
          ? ` und ${formatNumber(generation.units)} weitere Anlagen mit Kraft-Wärme-Kopplung${generation.kw === null ? '' : ` mit ${formatPower(generation.kw)}`}`
          : ''}
        .
      </p>
      <p className="mt-2 text-sm text-muted">
        Kleinere und private Anlagen werden aus Datenschutzgründen nur zusammengefasst für das ganze Stadtgebiet gezeigt.
      </p>
      <p className="mt-2 text-sm text-muted">
        Quelle: Marktstammdatenregister, Bundesnetzagentur, dl-de/by-2-0, Daten verändert; Ladesäulenregister der Bundesnetzagentur;
        Karte © OpenStreetMap-Mitwirkende.
      </p>
    </section>
  );
}
