import { expect, openNavigation, test } from './support';

test.describe('Startseite', () => {
  test('zeigt Live-Wert, Kennzahlen und die Karten des Dashboards', async ({ page }) => {
    await page.goto('/');

    await expect(page).toHaveTitle('Singoldstrom – Sonnenstrom in Schwabmünchen');
    await expect(page.getByTestId('live-kw')).toHaveText(/8\.412/);
    await expect(page.getByText('Installierte PV-Leistung')).toBeVisible();
    for (const heading of ['Beste Zeit für Strom', 'Ausbau', 'Ausrichtung der Anlagen', 'Ende der EEG-Förderung', 'Batteriespeicher im Detail', 'Balkonkraftwerke']) {
      await expect(page.getByRole('heading', { name: heading, exact: true })).toBeVisible();
    }
    // Die Charts werden nachgeladen und wirklich gezeichnet
    await expect(page.getByRole('img', { name: /Förderung endet, 2024 bis 2031/ }).locator('svg .recharts-bar-rectangle').first()).toBeVisible();
    await expect(page.getByRole('img', { name: /Tageskurve an einem wolkenlosen 21\. Juni/ }).locator('svg .recharts-line-curve')).toHaveCount(2);
    await expect(page.getByRole('contentinfo')).toContainText('kein offizielles Angebot der Stadt');
    await expect(page.getByRole('contentinfo')).toContainText('Marktstammdatenregister');
  });

  test('passt ohne waagerechtes Scrollen in die Breite', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { name: 'Ende der EEG-Förderung' })).toBeVisible();

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
  });
});

test.describe('Navigation', () => {
  test('führt über das Menü zu den Ladesäulen und zeichnet die Karte', async ({ page }) => {
    await page.goto('/');
    const navigation = await openNavigation(page);
    await navigation.getByRole('link', { name: 'Ladesäulen' }).click();

    await expect(page).toHaveURL(/\/ladesaeulen$/);
    await expect(page).toHaveTitle('Ladesäulen – Singoldstrom');
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await expect(page.locator('.leaflet-container').first()).toBeVisible();
    await expect(page.locator('.leaflet-tile-loaded').first()).toBeVisible();
  });

  test('meldet eine unbekannte Adresse als nicht gefunden', async ({ page }) => {
    await page.goto('/gibt-es-nicht');

    await expect(page.getByRole('heading', { level: 1 })).toContainText(/nicht gefunden/i);
    await expect(page.getByRole('banner')).toBeVisible();
  });
});

test.describe('Farbschema', () => {
  test('folgt dem System, lässt sich umschalten und bleibt nach dem Neuladen', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'light' });
    await page.goto('/ueber');
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');

    await page.getByRole('button', { name: 'Dunklen Modus einschalten' }).click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
    await expect(page.getByRole('button', { name: 'Hellen Modus einschalten' })).toBeVisible();

    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
  });
});

test.describe('Methodik', () => {
  test('zeigt Annahmen und die Prognosegüte aus der API', async ({ page }) => {
    await page.goto('/methodik');

    await expect(page.getByTestId('assumptions')).toContainText('Performance Ratio: 0,80');
    await expect(page.getByTestId('accuracy-summary')).toContainText('18 % über dem Satellitenwert');
    await expect(page.getByRole('table').filter({ hasText: 'Wettermodell' }).getByRole('row')).toHaveCount(4);
  });
});

test.describe('Widget', () => {
  test('kommt ohne Kopf und Fuß aus und nimmt das Farbschema aus der Adresse', async ({ page }) => {
    await page.goto('/widget?theme=dunkel');

    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
    await expect(page.getByText('3.412 kW')).toBeVisible();
    await expect(page.getByRole('banner')).toHaveCount(0);
    await expect(page.getByRole('contentinfo')).toHaveCount(0);
  });
});
