import { useDeferredValue, useMemo, useState } from 'react';
import type { Scenario } from '../api/types';
import { ChartTable } from '../components/dashboard/ChartTable';
import { Placeholder } from '../components/dashboard/Placeholder';
import { useApi } from '../hooks/useApi';
import { formatNumber, formatPercent } from '../lib/format';
import { simulate, type SimulationResult } from '../lib/scenario';

const MONTHS = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
const MAX_PV_PERCENT = 200;
const MAX_STORAGE_MWH = 200;

/** „Jede Anlage mit Speicher“: Anlagen ohne Speicher × mittlere Speichergröße, in MWh */
function storagePerUnitMwh(current: Scenario['current']): number {
  if (current.storageUnits === 0) {
    return 0;
  }
  const missing = Math.max(0, current.pvUnits - current.storageUnits);
  return Math.min(MAX_STORAGE_MWH, Math.round((missing * current.storageKwh) / current.storageUnits / 1000));
}

export function ScenarioPage() {
  const scenario = useApi<Scenario>('/api/scenario');

  return (
    <>
      <div className="bg-hero pb-20 pt-6 text-white">
        <div className="container-page">
          <h1 className="font-display text-4xl font-semibold sm:text-5xl">Was wäre, wenn …?</h1>
          <p className="mt-3 max-w-2xl text-hero-muted">
            Mehr Solaranlagen, mehr Speicher: Wie viel ihres Strombedarfs könnte die Stadt dann aus eigenem Sonnenstrom decken?
          </p>
        </div>
      </div>
      <div className="container-page -mt-10">
        {scenario.status === 'ok' ? (
          <ScenarioSliders data={scenario.data} />
        ) : scenario.status === 'error' ? (
          <p className="card">
            {/* 503: the reference year file has not been built yet, which no retry fixes */}
            {scenario.error === 'HTTP 503'
              ? 'Das Gedankenspiel ist noch nicht eingerichtet: Es fehlt noch das Wetterjahr, auf dem es rechnet.'
              : 'Das Gedankenspiel ist gerade nicht verfügbar. Bitte später noch einmal versuchen.'}
          </p>
        ) : (
          <Placeholder state="loading" label="Gedankenspiel" />
        )}
      </div>
    </>
  );
}

function ScenarioSliders({ data }: { data: Scenario }) {
  const [pvPercent, setPvPercent] = useState(0);
  const [storageMwh, setStorageMwh] = useState(0);
  const [turbines, setTurbines] = useState(0);
  // Ohne Windreihe im Wetterjahr gibt es keinen Wind-Regler
  const wind = data.windPerKw === null ? null : data.assumptions.wind;
  const windMw = ((wind?.turbineKw ?? 0) * turbines) / 1000;
  const windFullLoadHours = useMemo(() => (data.windPerKw ?? []).reduce((sum, value) => sum + value, 0), [data.windPerKw]);
  const deferredTurbines = useDeferredValue(turbines);
  const deferredPv = useDeferredValue(pvPercent);
  const deferredStorage = useDeferredValue(storageMwh);
  const efficiency = data.assumptions.roundTripEfficiency;
  // Wasserkraft: fest eingerechnet, ohne Regler
  const hydroKw = data.current.hydroKw;
  const sources = ['Sonne', ...(wind ? ['Wind'] : []), ...(hydroKw > 0 ? ['Wasserkraft'] : [])];
  const sourceList = sources.length > 1 ? `${sources.slice(0, -1).join(', ')} und ${sources[sources.length - 1]}` : null;

  const today = useMemo(
    () => simulate({ ...data, kwp: data.current.pvKwp, storageKwh: data.current.storageKwh, efficiency, hydroKw }),
    [data, efficiency, hydroKw],
  );
  const result = useMemo(
    () =>
      simulate({
        ...data,
        kwp: data.current.pvKwp * (1 + deferredPv / 100),
        storageKwh: data.current.storageKwh + deferredStorage * 1000,
        efficiency,
        windKw: (wind?.turbineKw ?? 0) * deferredTurbines,
        hydroKw,
      }),
    [data, deferredPv, deferredStorage, deferredTurbines, efficiency, wind, hydroKw],
  );
  const preset =
    (pv: number, storage: number, windTurbines = 0) =>
    () => {
      setPvPercent(pv);
      setStorageMwh(storage);
      setTurbines(windTurbines);
    };

  return (
    <div className="grid grid-cols-[minmax(0,1fr)] gap-8">
      <section aria-labelledby="scenario-heading" className="card">
        <p className="mb-4 inline-block rounded-full bg-hint px-3 py-1 text-sm font-semibold text-hint-text">Gedankenspiel, keine Prognose</p>
        <h2 id="scenario-heading" className="text-h2 font-semibold">
          Regler
        </h2>
        <div role="group" aria-label="Voreinstellungen" className="mt-4 flex flex-wrap gap-2">
          <PresetButton label="Heute" onClick={preset(0, 0)} />
          <PresetButton label="Doppelt so viel PV" onClick={preset(100, 0)} />
          <PresetButton label="Jede Anlage mit Speicher" onClick={preset(0, storagePerUnitMwh(data.current))} />
          {wind ? <PresetButton label="Ein Windrad" onClick={preset(0, 0, 1)} /> : null}
        </div>
        <label className="mt-6 block font-semibold" htmlFor="scenario-pv">
          Zusätzliche PV: +{formatNumber(pvPercent)} % ({formatNumber((data.current.pvKwp * pvPercent) / 100 / 1000, 1)} MWp)
        </label>
        <input
          id="scenario-pv"
          type="range"
          min={0}
          max={MAX_PV_PERCENT}
          step={10}
          value={pvPercent}
          onChange={(event) => setPvPercent(Number(event.target.value))}
          className="mt-2 w-full accent-sun"
        />
        <label className="mt-6 block font-semibold" htmlFor="scenario-storage">
          Zusätzlicher Speicher: +{formatNumber(storageMwh)} MWh
        </label>
        <input
          id="scenario-storage"
          type="range"
          min={0}
          max={MAX_STORAGE_MWH}
          step={1}
          value={storageMwh}
          onChange={(event) => setStorageMwh(Number(event.target.value))}
          className="mt-2 w-full accent-sun"
        />
        {wind ? (
          <>
            <label className="mt-6 block font-semibold" htmlFor="scenario-wind">
              Windräder: {formatNumber(turbines)} ({formatNumber(windMw, Number.isInteger(windMw) ? 0 : 1)} MW)
            </label>
            <input
              id="scenario-wind"
              type="range"
              min={0}
              max={wind.maxTurbines}
              step={1}
              value={turbines}
              onChange={(event) => setTurbines(Number(event.target.value))}
              aria-describedby="scenario-wind-hint"
              className="mt-2 w-full accent-sun"
            />
            <p id="scenario-wind-hint" className="mt-2 text-sm text-muted">
              In Schwabmünchen steht kein Windrad. Das Gedankenspiel sagt nichts darüber, ob und wo eines gebaut werden dürfte.
            </p>
          </>
        ) : null}
      </section>

      <section aria-labelledby="scenario-result-heading" className="card">
        <h2 id="scenario-result-heading" className="text-h2 font-semibold">
          Ergebnis für das Wetterjahr {data.year}
        </h2>
        <dl className="mt-4 grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-2">
          <Figure
            label="Zeitgleich gedeckt"
            note={
              sourceList
                ? `Anteil des Verbrauchs, der direkt oder aus dem Speicher mit eigenem Strom aus ${sourceList} gedeckt wird`
                : 'Anteil des Verbrauchs, der direkt oder aus dem Speicher mit Sonnenstrom gedeckt wird'
            }
            today={formatPercent(today.coveredShare)}
            scenario={formatPercent(result.coveredShare)}
            testId="covered"
          />
          <Figure
            label="Bilanziell"
            note={
              sourceList
                ? `Strom aus ${sourceList} im Jahr geteilt durch den Jahresverbrauch; der Speicher ändert daran nichts`
                : 'Sonnenstrom im Jahr geteilt durch den Jahresverbrauch; der Speicher ändert daran nichts'
            }
            today={formatPercent(today.balanceShare)}
            scenario={formatPercent(result.balanceShare)}
            testId="balance"
          />
        </dl>
        {turbines > 0 ? (
          <p className="mt-4 text-muted" data-testid="scenario-wind-yield">
            Erzeugung Wind im Jahr: {formatNumber(result.windMwh)} MWh, Sonne: {formatNumber(result.pvMwh)} MWh
          </p>
        ) : null}
        {hydroKw > 0 ? (
          <p className="mt-4 text-muted" data-testid="scenario-hydro">
            Erzeugung Wasserkraft: {formatNumber(result.hydroMwh)} MWh. Wasserkraft ist als gleichmäßiges Band eingerechnet. In Wirklichkeit
            schwankt sie mit dem Abfluss.
          </p>
        ) : null}
        <MonthBars result={result} />
      </section>

      <section aria-labelledby="scenario-assumptions-heading" className="card">
        <h2 id="scenario-assumptions-heading" className="text-h2 font-semibold">
          Annahmen
        </h2>
        <ul className="mt-3 list-disc space-y-1.5 pl-6 text-muted">
          <li>
            Wetter und Verbrauch von {data.year}: Einstrahlung stündlich aus dem Open-Meteo-Archiv, Verbrauch aus dem Energienutzungsplan
            und den BDEW-Lastprofilen.
          </li>
          <li>Zusätzliche PV-Anlagen sind so ausgerichtet wie die heutigen.</li>
          {data.assumptions.hydro ? (
            <li>
              Die Wasserkraft der Stadt liefert in jeder Stunde gleich viel: ihre installierte Leistung mal{' '}
              {formatNumber(data.assumptions.hydro.fullLoadHours)} Volllaststunden, verteilt auf das ganze Jahr. Trockene und nasse
              Zeiten bildet das nicht ab.
            </li>
          ) : null}
          {wind ? (
            <li>
              Ein gedachtes Windrad hat {formatNumber(wind.turbineKw / 1000, 1)} MW Nennleistung und {formatNumber(wind.hubHeightM)} m
              Nabenhöhe. Sein Ertrag folgt der stündlichen Windgeschwindigkeit aus dem Open-Meteo-Archiv und einer allgemeinen Kennlinie
              einer Schwachwindanlage, abzüglich {formatPercent(1 - wind.lossFactor)} für Stillstand, Verluste und Abschaltungen. Für{' '}
              {data.year} ergibt das rund {formatNumber(windFullLoadHours)} Volllaststunden. Das Wettermodell kennt keine einzelnen
              Standorte; der Ertrag ist nur grob richtig und eher vorsichtig. Mehr dazu in der{' '}
              <a href="/methodik">Methodik</a>.
            </li>
          ) : null}
          <li>
            Alle Speicher zählen als ein gemeinsamer Speicher der Stadt. In Wirklichkeit versorgt ein Hausspeicher nur sein eigenes Haus;
            die zeitgleiche Deckung ist deshalb eine Obergrenze.
          </li>
          <li>
            Der Speicher lädt nur mit Überschuss und entlädt, sobald die Sonne nicht reicht; kein Laden aus dem Netz, keine
            Leistungsgrenze. Wirkungsgrad eines vollen Zyklus: {formatPercent(efficiency)}.
          </li>
          <li>
            Heute: {formatNumber(data.current.pvKwp / 1000, 1)} MWp PV und {formatNumber(data.current.storageKwh / 1000, 1)} MWh Speicher
            laut Marktstammdatenregister.
          </li>
        </ul>
      </section>
    </div>
  );
}

function PresetButton({ label, onClick }: { label: string; onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} className="min-h-11 rounded-full bg-track px-4 text-sm font-semibold hover:text-text">
      {label}
    </button>
  );
}

function Figure({ label, note, today, scenario, testId }: { label: string; note: string; today: string; scenario: string; testId: string }) {
  return (
    <div className="rounded-tile bg-track px-4 py-3">
      <dt className="text-sm text-muted">{label}</dt>
      <dd className="mt-1 font-display text-2xl font-semibold tabular-nums">
        <span className="text-muted" data-testid={`today-${testId}`}>
          {today}
        </span>
        <span className="mx-2 text-muted" aria-label="wird zu">
          →
        </span>
        <span data-testid={`scenario-${testId}`}>{scenario}</span>
      </dd>
      <dd className="mt-1 text-xs text-muted">{note}</dd>
    </div>
  );
}

/** Zeitgleiche Deckung je Monat als einfache Balken (ohne Chart-Bibliothek), Tabelle für Screenreader */
function MonthBars({ result }: { result: SimulationResult }) {
  const months = result.monthlyCovered.map((share, index) => ({ label: MONTHS[index] ?? '', share }));

  return (
    <div className="mt-6">
      <h3 className="text-sm font-semibold text-muted">Zeitgleich gedeckt je Monat</h3>
      <div className="mt-3 flex h-40 items-end gap-1" aria-hidden="true">
        {months.map((month) => (
          <div key={month.label} className="flex h-full min-w-0 flex-1 flex-col justify-end text-center">
            <div className="rounded-t bg-sun" style={{ height: `${Math.min(100, month.share * 100)}%` }} />
            <span className="mt-1 truncate text-xs text-muted">{month.label}</span>
          </div>
        ))}
      </div>
      <ChartTable
        caption="Zeitgleiche Deckung je Monat"
        head={['Monat', 'Gedeckt']}
        rows={months.map((month) => [month.label, formatPercent(month.share)])}
      />
    </div>
  );
}
