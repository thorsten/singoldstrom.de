import { expect, test } from './support';

/** Jede Seite mit ihrem Titel; die Fehlerprüfung aus support.ts läuft bei jeder mit */
const PAGES: [path: string, title: string][] = [
  ['/', 'Singoldstrom – Sonnenstrom in Schwabmünchen'],
  ['/ladesaeulen', 'Ladesäulen – Singoldstrom'],
  ['/karte', 'Anlagenkarte – Singoldstrom'],
  ['/meine-anlage', 'Meine Anlage fehlt? – Singoldstrom'],
  ['/szenario', 'Gedankenspiel: mehr Sonne, mehr Speicher – Singoldstrom'],
  ['/netz', 'Stromnetz – Singoldstrom'],
  ['/rekorde', 'Rekorde – Singoldstrom'],
  ['/rueckblick', 'Jahresrückblick – Singoldstrom'],
  ['/rueckblick/2025', 'Jahresrückblick – Singoldstrom'],
  ['/rueckblick/2026/11', 'Monatsbericht – Singoldstrom'],
  ['/ueber', 'Über das Projekt – Singoldstrom'],
  ['/methodik', 'Methodik – Singoldstrom'],
  ['/daten', 'Daten – Singoldstrom'],
  ['/entwickler', 'API und Home Assistant – Singoldstrom'],
  ['/einbetten', 'Einbetten und Kiosk – Singoldstrom'],
  ['/status', 'Status – Singoldstrom'],
  ['/impressum', 'Impressum – Singoldstrom'],
  ['/datenschutz', 'Datenschutz – Singoldstrom'],
];

for (const [path, title] of PAGES) {
  test(`${path} lädt ohne Fehler`, async ({ page }) => {
    await page.goto(path);

    await expect(page).toHaveTitle(title);
    await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
    await expect(page.getByRole('contentinfo')).toBeVisible();
    // Nichts hängt im Ladezustand fest
    await expect(page.getByText(/wird geladen|werden geladen/)).toHaveCount(0);
  });
}

test('/kiosk zeigt die Vollbildansicht ohne Navigation', async ({ page }) => {
  await page.goto('/kiosk');

  await expect(page).toHaveTitle('Kiosk – Singoldstrom');
  await expect(page.getByRole('navigation', { name: 'Hauptnavigation' })).toHaveCount(0);
  await expect(page.locator('#app')).not.toBeEmpty();
});
