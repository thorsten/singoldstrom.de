import { ProsePage } from './ProsePage';

interface DataFile {
  name: string;
  title: string;
  columns: string;
  sources: string;
  license: string;
}

const FILES: DataFile[] = [
  {
    name: 'tagesertraege',
    title: 'Tageserträge',
    columns: 'day (Datum), energy_kwh, peak_kw, green_minutes, satellite_corrected (1 = mit Satellitendaten nachkorrigiert)',
    sources: 'Schätzung von Singoldstrom auf Basis des Marktstammdatenregisters (Bundesnetzagentur, dl-de/by-2-0) und von Open-Meteo (CC BY 4.0)',
    license: 'CC BY 4.0, Namensnennung „Singoldstrom, Daten verändert“',
  },
  {
    name: 'zubau',
    title: 'Zubau pro Jahr',
    columns: 'year, added_units, cumulative_units, added_kwp, cumulative_kwp, added_storage_kwh, cumulative_storage_kwh',
    sources: 'Marktstammdatenregister, Bundesnetzagentur',
    license: 'dl-de/by-2-0, Daten verändert (auf Schwabmünchen gefiltert und zusammengefasst)',
  },
  {
    name: 'nutzungsbereiche',
    title: 'Nutzungsbereiche',
    columns: 'group (usage = Nutzung, location = Lage), segment, units, kwp, share (Anteil an der Leistung, 0–1)',
    sources: 'Marktstammdatenregister, Bundesnetzagentur',
    license: 'dl-de/by-2-0, Daten verändert (zusammengefasst)',
  },
  {
    name: 'e-auto-anteil',
    title: 'E-Auto-Anteil',
    columns: 'municipality, ags (Gemeindeschlüssel), reported_at (Stichtag), ev_share_percent',
    sources: 'Kraftfahrt-Bundesamt, Pkw mit Elektroantrieb (Gemeinden)',
    license: 'dl-de/by-2-0, eigene Darstellung',
  },
];

export function DataPage() {
  return (
    <ProsePage title="Daten">
      <p>
        Die Zahlen hinter dem Dashboard als CSV-Dateien zum Weiterverwenden. Alle Dateien sind zusammengefasst und enthalten
        keine einzelnen Anlagen.
      </p>
      {FILES.map((file) => (
        <section key={file.name} aria-labelledby={`file-${file.name}`}>
          <h2 id={`file-${file.name}`}>{file.title}</h2>
          <p>
            <a href={`/api/data/${file.name}.csv`} download>
              singoldstrom-{file.name}.csv herunterladen
            </a>
          </p>
          <ul>
            <li>Spalten: {file.columns}</li>
            <li>Quelle: {file.sources}</li>
            <li>Lizenz: {file.license}</li>
          </ul>
        </section>
      ))}
      <h2>Format</h2>
      <p>
        UTF-8, Komma als Trennzeichen, Punkt als Dezimalzeichen, erste Zeile mit Spaltennamen. In Excel über „Daten“ → „Aus
        Text/CSV“ öffnen und als Trennzeichen „Komma“ wählen; ein Doppelklick auf die Datei liest sie mit deutschen
        Einstellungen falsch ein.
      </p>
      <h2>Lizenzen</h2>
      <p>
        Eigene Schätzungen stehen unter{' '}
        <a href="https://creativecommons.org/licenses/by/4.0/deed.de">CC BY 4.0</a>. Die Lizenzen der Ursprungsdaten gelten
        weiter: <a href="https://www.govdata.de/dl-de/by-2-0">Datenlizenz Deutschland – Namensnennung 2.0</a> für
        Marktstammdatenregister und Kraftfahrt-Bundesamt, CC BY 4.0 für Open-Meteo.
      </p>
    </ProsePage>
  );
}
