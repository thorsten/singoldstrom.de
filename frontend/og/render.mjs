// Rendert die Vorschaubilder je Seite (public/og/<seite>.png) aus og-image.html und pages.json.
// Aufruf: node frontend/og/render.mjs   (Chromium über CHROME_PATH, sonst „chromium“ im PATH)
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const target = join(here, '..', '..', 'public', 'og');
const chrome = process.env.CHROME_PATH ?? 'chromium';
const pages = JSON.parse(readFileSync(join(here, 'pages.json'), 'utf8'));

mkdirSync(target, { recursive: true });
for (const [name, page] of Object.entries(pages)) {
  const url = pathToFileURL(join(here, 'og-image.html'));
  url.searchParams.set('title', page.title);
  url.searchParams.set('text', page.text);
  execFileSync(
    chrome,
    ['--headless', '--no-sandbox', '--hide-scrollbars', '--window-size=1200,630', `--screenshot=${join(target, `${name}.png`)}`, url.href],
    { stdio: 'ignore' },
  );
  console.log(`public/og/${name}.png`);
}
