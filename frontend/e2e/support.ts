import { expect, test as base, type Locator, type Page } from '@playwright/test';

/** Zeitpunkt der Fixtures (src/test/fixtures.ts): 17.12.2026, 12:00 Uhr Ortszeit */
export const NOW = new Date('2026-12-17T12:00:00+01:00');

/**
 * Jede Seite läuft mit fester Uhr und sammelt Fehler: Ausnahmen im Skript, console.error und fehlgeschlagene Anfragen
 * an die eigene Adresse lassen den Test scheitern.
 */
export const test = base.extend<{ problems: string[] }>({
  problems: [
    async ({ page }, use) => {
      const problems: string[] = [];
      page.on('pageerror', (error) => problems.push(`pageerror: ${error.message}`));
      page.on('console', (message) => {
        if (message.type() === 'error') {
          problems.push(`console: ${message.text()}`);
        }
      });
      page.on('response', (response) => {
        if (response.status() >= 400) {
          problems.push(`${response.status()} ${response.url()}`);
        }
      });
      await page.clock.setFixedTime(NOW);
      await use(problems);
      expect(problems).toEqual([]);
    },
    { auto: true },
  ],
});

export { expect };

/** Die Navigation der Kopfzeile; auf schmalen Bildschirmen wird dafür erst das Menü geöffnet */
export async function openNavigation(page: Page): Promise<Locator> {
  const button = page.getByRole('button', { name: 'Menü öffnen' });
  if (await button.isVisible()) {
    await button.click();
    return page.getByRole('navigation', { name: 'Menü' });
  }
  return page.getByRole('navigation', { name: 'Hauptnavigation' });
}
