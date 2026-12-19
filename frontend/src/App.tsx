import type { ReactElement } from 'react';
import { DataStatus } from './components/layout/DataStatus';
import { PageShell } from './components/layout/PageShell';
import { AboutPage } from './pages/AboutPage';
import { ChargingPage } from './pages/ChargingPage';
import { DataPage } from './pages/DataPage';
import { EasyLanguagePage } from './pages/EasyLanguagePage';
import { HomePage } from './pages/HomePage';
import { ImprintPage } from './pages/ImprintPage';
import { MyUnitPage } from './pages/MyUnitPage';
import { NotFoundPage } from './pages/NotFoundPage';
import { PrivacyPage } from './pages/PrivacyPage';
import { RecordsPage } from './pages/RecordsPage';
import { ScenarioPage } from './pages/ScenarioPage';
import { StatusPage } from './pages/StatusPage';

const ROUTES: Record<string, { title: string; render: () => ReactElement }> = {
  '/': { title: 'Singoldstrom – Sonnenstrom in Schwabmünchen', render: () => <HomePage /> },
  '/ladesaeulen': { title: 'Ladesäulen – Singoldstrom', render: () => <ChargingPage /> },
  '/meine-anlage': { title: 'Meine Anlage fehlt? – Singoldstrom', render: () => <MyUnitPage /> },
  '/szenario': { title: 'Gedankenspiel: mehr Sonne, mehr Speicher – Singoldstrom', render: () => <ScenarioPage /> },
  '/rekorde': { title: 'Rekorde – Singoldstrom', render: () => <RecordsPage /> },
  '/ueber': { title: 'Über & Methodik – Singoldstrom', render: () => <AboutPage /> },
  '/leichte-sprache': { title: 'Leichte Sprache – Singoldstrom', render: () => <EasyLanguagePage /> },
  '/daten': { title: 'Daten – Singoldstrom', render: () => <DataPage /> },
  '/status': { title: 'Status – Singoldstrom', render: () => <StatusPage /> },
  '/impressum': { title: 'Impressum – Singoldstrom', render: () => <ImprintPage /> },
  '/datenschutz': { title: 'Datenschutz – Singoldstrom', render: () => <PrivacyPage /> },
};

export function normalizePath(path: string): string {
  const trimmed = path.replace(/\/+$/, '');
  return trimmed === '' ? '/' : trimmed;
}

export function App({ path }: { path: string }) {
  const normalized = normalizePath(path);
  const route = ROUTES[normalized];
  if (route) {
    document.title = route.title;
  }

  return (
    <PageShell path={normalized} dataStatus={<DataStatus />}>
      {route ? route.render() : <NotFoundPage />}
    </PageShell>
  );
}
