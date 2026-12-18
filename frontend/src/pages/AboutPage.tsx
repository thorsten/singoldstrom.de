import type { Meta } from '../api/types';
import { useApi } from '../hooks/useApi';
import { formatDateTime, formatNumber, formatPercent } from '../lib/format';
import { ProsePage } from './ProsePage';
import portrait from '../assets/thorsten-rinne.webp';

function azimuthLabel(azimuth: number): string {
  return azimuth === 0 ? 'Süd' : `${formatNumber(azimuth)}° (0° = Süd)`;
}

export function AboutPage() {
  const meta = useApi<Meta>('/api/meta');

  return (
    <ProsePage title="Über & Methodik">
      <p>
        Singoldstrom schätzt, wie viel Sonnenstrom die Photovoltaikanlagen in Schwabmünchen gerade erzeugen. Gemessen wird dabei
        nichts: Die Werte sind eine Hochrechnung aus öffentlichen Daten.
      </p>

      <h2>So rechnen wir</h2>
      <ol className="list-decimal space-y-2 pl-6">
        <li>
          Aus dem Marktstammdatenregister kommen alle Solaranlagen der Stadt mit Leistung, Ausrichtung und Neigung. Anlagen in
          Planung und stillgelegte Anlagen zählen nicht mit.
        </li>
        <li>Die Anlagen werden nach Ausrichtung und Neigung zu Gruppen zusammengefasst.</li>
        <li>
          Für jede Gruppe holen wir alle 15 Minuten die Einstrahlung auf die geneigte Fläche (in W/m²) von Open-Meteo, für die
          Stadtmitte.
        </li>
        <li>
          Wettermodelle übersehen oft Nebel und Hochnebel und überschätzen dann die Einstrahlung. Deshalb ersetzen wir einmal pro
          Stunde die Werte der letzten zwei Tage durch die Einstrahlung, die Satelliten tatsächlich gemessen haben (EUMETSAT LSA
          SAF, über Open-Meteo). Die Satellitendaten kommen mit ein bis zwei Stunden Verzögerung: Die Zahl „erzeugt gerade“
          beruht auf dem Wettermodell, „Heute bisher“, „Gestern“ und der Tagesverlauf werden nachträglich korrigiert.
        </li>
        <li>
          Geschätzte Leistung = Σ installierte Leistung × Einstrahlung ÷ 1000 W/m² × Performance Ratio. Die Performance Ratio
          fasst Verluste durch Wechselrichter, Temperatur, Verschmutzung und Verschattung pauschal zusammen.
        </li>
      </ol>

      <h2>Annahmen</h2>
      {meta.status === 'ok' ? (
        <ul data-testid="assumptions">
          <li>Performance Ratio: {formatNumber(meta.data.assumptions.performanceRatio, 2)}</li>
          <li>
            Fehlt im Register die Ausrichtung oder Neigung, rechnen wir mit {azimuthLabel(meta.data.assumptions.fallbackAzimuth)} und{' '}
            {formatNumber(meta.data.assumptions.fallbackTilt)}° Neigung. Das betrifft{' '}
            {formatPercent(meta.data.assumptions.fallbackShare)} der installierten Leistung.
          </li>
          <li>Ost-West-Anlagen zählen je zur Hälfte nach Osten und nach Westen.</li>
          <li>
            Nachgeführte Anlagen rechnen wir als Süd mit {formatNumber(meta.data.assumptions.trackedTilt)}° Neigung und dem Faktor{' '}
            {formatNumber(meta.data.assumptions.trackedFactor, 1)}.
          </li>
          <li>
            Neigungsklassen aus dem Register gehen mit ihrem Mittelwert ein (z. B. „21–40 Grad“ als 30°, „90 Grad“ für Fassaden).
          </li>
          <li>
            „Jetzt grün laden“ erscheint, wenn die aktuelle Schätzung mindestens {formatPercent(meta.data.assumptions.greenThreshold)}{' '}
            des heutigen Maximums erreicht.
          </li>
        </ul>
      ) : (
        <p role="status">{meta.status === 'loading' ? 'Annahmen werden geladen …' : 'Annahmen konnten nicht geladen werden.'}</p>
      )}

      <h2>Grenzen</h2>
      <p>
        Schnee, Verschattung, Abregelung und Ausfälle einzelner Anlagen kennt die Schätzung nicht. Die Einstrahlung gilt für die
        Stadtmitte. Kleine Anlagen zeigen wir nie einzeln, sondern nur zusammengefasst.
      </p>

      <h2>Quellen und Datenstand</h2>
      {meta.status === 'ok' ? (
        <ul>
          {meta.data.sources.map((source) => {
            // Forecast and satellite irradiance are fetched by the same cron run
            const run =
              meta.data.imports[
                source.key === 'open-meteo' || source.key === 'satellite' ? 'irradiance' : (source.key as 'mastr' | 'charging')
              ];
            return (
              <li key={source.key}>
                <a href={source.url}>{source.name}</a>, {source.publisher}, {source.license}
                {run.lastSuccessAt ? ` – Stand ${formatDateTime(run.lastSuccessAt)}` : ''}
              </li>
            );
          })}
        </ul>
      ) : null}

      <h2>Über mich</h2>
      <div className="flex flex-col items-start gap-5 sm:flex-row">
        <img
          src={portrait}
          alt="Thorsten Rinne"
          width={160}
          height={160}
          loading="lazy"
          className="m-0 size-32 shrink-0 rounded-full object-cover sm:size-40"
        />
        <p className="m-0">
          Ich bin Thorsten Rinne, wohne in Schwabmünchen und entwickle beruflich Software. Auf meinem eigenen Dach erzeugt
          eine Photovoltaikanlage Strom, und irgendwann wollte ich wissen, was alle Anlagen der Stadt zusammen leisten.
          Singoldstrom betreibe ich privat und ohne Werbung; Hinweise, Fehler und Ideen nehme ich gern per{' '}
          <a href="mailto:thorsten@singoldstrom.de">E-Mail</a> an.
        </p>
      </div>
    </ProsePage>
  );
}
