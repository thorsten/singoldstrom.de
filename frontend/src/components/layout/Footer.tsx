import type { ReactNode } from 'react';

export interface FooterProps {
  /** Datenstand, z. B. „MaStR: 14.12.2026“ – kommt aus /api/meta */
  dataStatus?: ReactNode;
  /** Zusätzliche Quellenzeilen (<li>), z. B. der CO₂-Faktor, sobald konfiguriert */
  extraSources?: ReactNode;
}

export function Footer({ dataStatus, extraSources }: FooterProps) {
  return (
    <footer className="mt-16 bg-hero pb-[env(safe-area-inset-bottom)] text-hero-muted">
      <div className="container-page grid grid-cols-[minmax(0,1fr)] gap-8 py-10 text-sm md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div className="space-y-3">
          <h2 className="font-display text-base font-semibold text-white">Quellen</h2>
          <ul className="space-y-1.5">
            <li>
              Anlagen und Speicher: <a className="underline hover:text-white" href="https://www.marktstammdatenregister.de">Marktstammdatenregister</a>,
              Bundesnetzagentur,{' '}
              <a className="underline hover:text-white" href="https://www.govdata.de/dl-de/by-2-0">
                dl-de/by-2-0
              </a>
              , Daten verändert (auf Schwabmünchen gefiltert und zusammengefasst)
            </li>
            <li>
              Ladepunkte: <a className="underline hover:text-white" href="https://www.bundesnetzagentur.de/ladesaeulenregister">Ladesäulenregister</a>,
              Bundesnetzagentur,{' '}
              <a className="underline hover:text-white" href="https://creativecommons.org/licenses/by/4.0/deed.de">
                CC BY 4.0
              </a>
              , Daten verändert (auf den Umkreis gefiltert)
            </li>
            <li>
              Einstrahlung und Temperatur: <a className="underline hover:text-white" href="https://open-meteo.com">Open-Meteo.com</a>, CC BY 4.0;
              Nachkorrektur mit Satellitendaten von <a className="underline hover:text-white" href="https://lsa-saf.eumetsat.int">EUMETSAT LSA SAF</a>
            </li>
            <li>
              Börsenstrompreise: Bundesnetzagentur | SMARD.de, CC BY 4.0; Erneuerbaren-Anteil und Stromampel: Fraunhofer ISE, CC BY 4.0; beides über{' '}
              <a className="underline hover:text-white" href="https://www.energy-charts.info">Energy-Charts</a>
            </li>
            <li>
              Stromverbrauch:{' '}
              <a
                className="underline hover:text-white"
                href="https://schwabmuenchen.de/wp-content/uploads/2025/06/550629_bifa_iENP_KWP_LechWertach_Gem-einden_Gemeindeteil-Schwabmuenchen.pdf"
              >
                Energienutzungsplan Lech-Wertach
              </a>{' '}
              (bifa Umweltinstitut, 2025); Lastprofile:{' '}
              <a className="underline hover:text-white" href="https://www.bdew.de/energie/standardlastprofile-strom/">
                BDEW
              </a>
            </li>
            <li>
              E-Autos: Kraftfahrt-Bundesamt, Pkw mit Elektroantrieb (Gemeinden),{' '}
              <a className="underline hover:text-white" href="https://www.govdata.de/dl-de/by-2-0">
                Datenlizenz by-2-0
              </a>
              , eigene Darstellung
            </li>
            {extraSources}
            <li>
              Karte: © <a className="underline hover:text-white" href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>-Mitwirkende, ODbL
            </li>
          </ul>
          {dataStatus ? <p data-testid="data-status">{dataStatus}</p> : null}
          <p className="pt-2">Ein privates Projekt aus Schwabmünchen – kein offizielles Angebot der Stadt Schwabmünchen.</p>
          <p>
            Der Quellcode ist Open Source (MIT-Lizenz):{' '}
            <a className="underline hover:text-white" href="https://github.com/thorsten/singoldstrom.de">
              Quellcode auf GitHub
            </a>
          </p>
        </div>
        <nav aria-label="Weitere Seiten" className="md:justify-self-end">
          <ul className="flex flex-wrap gap-x-5 gap-y-2 md:flex-col">
            <li><a className="inline-flex min-h-11 items-center underline hover:text-white" href="/meine-anlage">Meine Anlage fehlt?</a></li>
            <li><a className="inline-flex min-h-11 items-center underline hover:text-white" href="/ueber">Über &amp; Methodik</a></li>
            <li><a className="inline-flex min-h-11 items-center underline hover:text-white" href="/status">Status</a></li>
            <li><a className="inline-flex min-h-11 items-center underline hover:text-white" href="/karte">Anlagenkarte</a></li>
            <li><a className="inline-flex min-h-11 items-center underline hover:text-white" href="/daten">Daten</a></li>
            <li><a className="inline-flex min-h-11 items-center underline hover:text-white" href="/rueckblick">Jahresrückblick</a></li>
            <li><a className="inline-flex min-h-11 items-center underline hover:text-white" href="/impressum">Impressum</a></li>
            <li><a className="inline-flex min-h-11 items-center underline hover:text-white" href="/datenschutz">Datenschutz</a></li>
          </ul>
        </nav>
      </div>
    </footer>
  );
}
