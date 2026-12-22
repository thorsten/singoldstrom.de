import type { ReactElement } from 'react';
import { DataStatus } from './components/layout/DataStatus';
import { PageShell } from './components/layout/PageShell';
import { AboutPage } from './pages/AboutPage';
import { ChargingPage } from './pages/ChargingPage';
import { DataPage } from './pages/DataPage';
import { DeveloperPage } from './pages/DeveloperPage';
import { EmbedPage } from './pages/EmbedPage';
import { GridPage } from './pages/GridPage';
import { HomePage } from './pages/HomePage';
import { ImprintPage } from './pages/ImprintPage';
import { KioskPage } from './pages/KioskPage';
import { MethodologyPage } from './pages/MethodologyPage';
import { MyUnitPage } from './pages/MyUnitPage';
import { NotFoundPage } from './pages/NotFoundPage';
import { PlantMapPage } from './pages/PlantMapPage';
import { PrivacyPage } from './pages/PrivacyPage';
import { RecordsPage } from './pages/RecordsPage';
import { MonthPage } from './pages/MonthPage';
import { ReviewPage } from './pages/ReviewPage';
import { ScenarioPage } from './pages/ScenarioPage';
import { StatusPage } from './pages/StatusPage';
import { WidgetPage } from './pages/WidgetPage';

const ROUTES: Record<string, { title: string; render: () => ReactElement }> = {
  '/': { title: 'SingoldStrom – Sonnenstrom in Schwabmünchen', render: () => <HomePage /> },
  '/ladesaeulen': { title: 'Ladesäulen – SingoldStrom', render: () => <ChargingPage /> },
  '/karte': { title: 'Anlagenkarte – SingoldStrom', render: () => <PlantMapPage /> },
  '/meine-anlage': { title: 'Meine Anlage fehlt? – SingoldStrom', render: () => <MyUnitPage /> },
  '/szenario': { title: 'Gedankenspiel: mehr Sonne, mehr Speicher – SingoldStrom', render: () => <ScenarioPage /> },
  '/netz': { title: 'Stromnetz – SingoldStrom', render: () => <GridPage /> },
  '/rekorde': { title: 'Rekorde – SingoldStrom', render: () => <RecordsPage /> },
  '/ueber': { title: 'Über das Projekt – SingoldStrom', render: () => <AboutPage /> },
  '/methodik': { title: 'Methodik – SingoldStrom', render: () => <MethodologyPage /> },
  '/daten': { title: 'Daten – SingoldStrom', render: () => <DataPage /> },
  '/entwickler': { title: 'API und Home Assistant – SingoldStrom', render: () => <DeveloperPage /> },
  '/einbetten': { title: 'Einbetten und Kiosk – SingoldStrom', render: () => <EmbedPage /> },
  '/widget': { title: 'Sonnenstrom in Schwabmünchen – SingoldStrom', render: () => <WidgetPage /> },
  '/kiosk': { title: 'Kiosk – SingoldStrom', render: () => <KioskPage /> },
  '/status': { title: 'Status – SingoldStrom', render: () => <StatusPage /> },
  '/impressum': { title: 'Impressum – SingoldStrom', render: () => <ImprintPage /> },
  '/datenschutz': { title: 'Datenschutz – SingoldStrom', render: () => <PrivacyPage /> },
};

/** Ansichten ohne Kopf, Navigation und Footer; für sie wird auch kein Service Worker registriert */
export const BARE_PATHS = ['/widget', '/kiosk'];

/** /rueckblick und /rueckblick/JJJJ */
const REVIEW_PATH = /^\/rueckblick(?:\/(\d{4}))?$/;
/** /rueckblick/JJJJ/MM: Monatsbericht */
const MONTH_PATH = /^\/rueckblick\/(\d{4})\/(0[1-9]|1[0-2])$/;

export function normalizePath(path: string): string {
  const trimmed = path.replace(/\/+$/, '');
  return trimmed === '' ? '/' : trimmed;
}

export function isBarePath(path: string): boolean {
  return BARE_PATHS.includes(normalizePath(path));
}

export function App({ path }: { path: string }) {
  const normalized = normalizePath(path);
  const review = REVIEW_PATH.exec(normalized);
  const month = MONTH_PATH.exec(normalized);
  const route = review
    ? { title: 'Jahresrückblick – SingoldStrom', render: () => <ReviewPage year={review[1] ? Number(review[1]) : null} /> }
    : month
      ? { title: 'Monatsbericht – SingoldStrom', render: () => <MonthPage month={`${month[1]}-${month[2]}`} /> }
      : ROUTES[normalized];
  if (route) {
    document.title = route.title;
  }

  if (isBarePath(normalized)) {
    return route ? route.render() : <NotFoundPage />;
  }

  return (
    <PageShell path={normalized} dataStatus={<DataStatus />}>
      {route ? route.render() : <NotFoundPage />}
    </PageShell>
  );
}
