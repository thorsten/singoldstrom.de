import type { ReactNode } from 'react';
import { Logo } from './Logo';

export interface FooterProps {
  /** Datenstand, z. B. „MaStR: 14.12.2026“ – kommt aus /api/meta */
  dataStatus?: ReactNode;
  /** Zusätzliche Quellenzeilen (<li>), z. B. der CO₂-Faktor, sobald konfiguriert */
  extraSources?: ReactNode;
}

interface FooterLink {
  href: string;
  label: string;
}

const LINK_GROUPS: { title: string; links: FooterLink[] }[] = [
  {
    title: 'Entdecken',
    links: [
      { href: '/karte', label: 'Anlagenkarte' },
      { href: '/netz', label: 'Stromnetz' },
      { href: '/rueckblick', label: 'Jahresrückblick' },
      { href: '/daten', label: 'Daten' },
    ],
  },
  {
    title: 'Projekt',
    links: [
      { href: '/ueber', label: 'Über das Projekt' },
      { href: '/methodik', label: 'Methodik' },
      { href: '/status', label: 'Status' },
      { href: '/entwickler', label: 'API und Home Assistant' },
      { href: '/einbetten', label: 'Einbetten und Kiosk' },
      { href: '/meine-anlage', label: 'Meine Anlage fehlt?' },
    ],
  },
  {
    title: 'Rechtliches',
    links: [
      { href: '/impressum', label: 'Impressum' },
      { href: '/datenschutz', label: 'Datenschutz' },
    ],
  },
];

const LINK = 'underline underline-offset-2 hover:text-white';

function Label({ children }: { children: ReactNode }) {
  return <span className="font-semibold text-white">{children}</span>;
}

export function Footer({ dataStatus, extraSources }: FooterProps) {
  return (
    <footer className="mt-16 bg-hero pb-[env(safe-area-inset-bottom)] text-sm text-hero-muted">
      <div className="container-page py-12">
        <div className="grid grid-cols-[minmax(0,1fr)] gap-10 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
          <div className="max-w-sm space-y-4">
            <Logo />
            <p>Geschätzter Sonnenstrom für Schwabmünchen, berechnet aus öffentlichen Daten.</p>
            <p>Ein privates Projekt aus Schwabmünchen – kein offizielles Angebot der Stadt Schwabmünchen.</p>
          </div>
          <nav aria-label="Weitere Seiten" className="grid grid-cols-2 gap-8 sm:grid-cols-3">
            {LINK_GROUPS.map((group) => (
              <div key={group.title}>
                <h2 className="font-display text-base font-semibold text-white">{group.title}</h2>
                <ul className="mt-2">
                  {group.links.map((link) => (
                    <li key={link.href}>
                      <a className="inline-flex min-h-11 items-center hover:text-white hover:underline" href={link.href}>
                        {link.label}
                      </a>
                    </li>
                  ))}
                </ul>
              </div>
            ))}
          </nav>
        </div>

        <div className="mt-10 border-t border-hero-line pt-8">
          <h2 className="font-display text-base font-semibold text-white">Quellen</h2>
          <ul className="mt-3 grid grid-cols-[minmax(0,1fr)] gap-x-10 gap-y-2.5 text-xs leading-relaxed md:grid-cols-2">
            <li>
              <Label>Anlagen und Speicher:</Label>{' '}
              <a className={LINK} href="https://www.marktstammdatenregister.de">
                Marktstammdatenregister
              </a>
              , Bundesnetzagentur,{' '}
              <a className={LINK} href="https://www.govdata.de/dl-de/by-2-0">
                dl-de/by-2-0
              </a>
              , Daten verändert (auf Schwabmünchen gefiltert und zusammengefasst)
            </li>
            <li>
              <Label>Ladepunkte:</Label>{' '}
              <a className={LINK} href="https://www.bundesnetzagentur.de/ladesaeulenregister">
                Ladesäulenregister
              </a>
              , Bundesnetzagentur,{' '}
              <a className={LINK} href="https://creativecommons.org/licenses/by/4.0/deed.de">
                CC BY 4.0
              </a>
              , Daten verändert (auf den Umkreis gefiltert)
            </li>
            <li>
              <Label>Einstrahlung und Temperatur:</Label>{' '}
              <a className={LINK} href="https://open-meteo.com">
                Open-Meteo.com
              </a>
              , CC BY 4.0; Nachkorrektur mit Satellitendaten von{' '}
              <a className={LINK} href="https://lsa-saf.eumetsat.int">
                EUMETSAT LSA SAF
              </a>
            </li>
            <li>
              <Label>Börsenstrompreise:</Label> Bundesnetzagentur | SMARD.de, CC BY 4.0; Erneuerbaren-Anteil und Stromampel: Fraunhofer
              ISE, CC BY 4.0; beides über{' '}
              <a className={LINK} href="https://www.energy-charts.info">
                Energy-Charts
              </a>
            </li>
            <li>
              <Label>Netzfrequenz und Strommix:</Label>{' '}
              <a className={LINK} href="https://www.energy-charts.info">
                Energy-Charts
              </a>{' '}
              / Fraunhofer ISE, CC BY 4.0
            </li>
            <li>
              <Label>Stromverbrauch:</Label>{' '}
              <a
                className={LINK}
                href="https://schwabmuenchen.de/wp-content/uploads/2025/06/550629_bifa_iENP_KWP_LechWertach_Gem-einden_Gemeindeteil-Schwabmuenchen.pdf"
              >
                Energienutzungsplan Lech-Wertach
              </a>{' '}
              (bifa Umweltinstitut, 2025); Lastprofile:{' '}
              <a className={LINK} href="https://www.bdew.de/energie/standardlastprofile-strom/">
                BDEW
              </a>
            </li>
            <li>
              <Label>E-Autos:</Label> Kraftfahrt-Bundesamt, Pkw mit Elektroantrieb (Gemeinden),{' '}
              <a className={LINK} href="https://www.govdata.de/dl-de/by-2-0">
                Datenlizenz by-2-0
              </a>
              , eigene Darstellung
            </li>
            <li>
              <Label>Pegeldaten:</Label> Datenquelle: Bayerisches Landesamt für Umwelt,{' '}
              <a className={LINK} href="https://www.lfu.bayern.de">
                www.lfu.bayern.de
              </a>
              , über den{' '}
              <a className={LINK} href="https://www.gkd.bayern.de">
                Gewässerkundlichen Dienst Bayern
              </a>
              ,{' '}
              <a className={LINK} href="https://creativecommons.org/licenses/by/4.0/deed.de">
                CC BY 4.0
              </a>
              , Abfluss der Pegel Türkheim und Langerringen
            </li>
            {extraSources}
            <li>
              <Label>Karte:</Label> ©{' '}
              <a className={LINK} href="https://www.openstreetmap.org/copyright">
                OpenStreetMap
              </a>
              -Mitwirkende, ODbL
            </li>
          </ul>
          {dataStatus ? (
            <p className="mt-6 text-xs" data-testid="data-status">
              {dataStatus}
            </p>
          ) : null}
        </div>
      </div>
    </footer>
  );
}
