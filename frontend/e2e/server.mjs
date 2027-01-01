// Testserver für Playwright und Lighthouse: liefert den Vite-Build (e2e/.build) mit festen API-Daten aus, ohne PHP und
// ohne Datenbank. Die Daten sind die Fixtures der Vitest-Tests (src/test/fixtures.ts), also gegen dieselben Typen geprüft.
// Die HTML-Hülle bildet templates/app.html.twig nach (Theme-Skript, Titel, Beschreibung, Manifest); wer dort etwas ändert,
// das Tests oder Lighthouse betrifft, zieht es hier nach. Die Startseite trägt wie dort die eingebetteten Antworten.
// Start: node e2e/server.mjs   (Port über E2E_PORT, Standard 4173)
import { createReadStream, existsSync, readFileSync, statSync } from 'node:fs';
import { createServer } from 'node:http';
import { dirname, extname, join, normalize } from 'node:path';
import { fileURLToPath } from 'node:url';
import { API } from '../src/test/fixtures.ts';

const here = dirname(fileURLToPath(import.meta.url));
const buildDir = join(here, '.build');
const publicDir = join(here, '..', '..', 'public');
const port = Number(process.env.E2E_PORT ?? 4173);

const TYPES = {
  '.css': 'text/css; charset=utf-8',
  '.js': 'text/javascript; charset=utf-8',
  '.json': 'application/json',
  '.png': 'image/png',
  '.svg': 'image/svg+xml',
  '.txt': 'text/plain; charset=utf-8',
  '.webmanifest': 'application/manifest+json',
  '.woff2': 'font/woff2',
};

// Leere, durchsichtige Kachel (1 × 1 px) für die Karten
const TILE = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64');

const manifestFile = join(buildDir, '.vite', 'manifest.json');
if (!existsSync(manifestFile)) {
  console.error('Kein Build unter e2e/.build. Zuerst: npm run build:e2e');
  process.exit(1);
}
const manifest = JSON.parse(readFileSync(manifestFile, 'utf8'));
const entry = manifest['src/main.tsx'];

/** Wie vite_entry_link_tags und vite_entry_script_tags: Styles, das Modul und modulepreload für seine Importe */
function assetTags() {
  const styles = (entry.css ?? []).map((file) => `<link rel="stylesheet" href="/build/${file}">`);
  const preloads = (entry.imports ?? []).map((key) => `<link rel="modulepreload" href="/build/${manifest[key].file}">`);
  return [...styles, `<script type="module" src="/build/${entry.file}"></script>`, ...preloads].join('\n    ');
}

/** Wie App\Api\InitialData: die Antworten für das erste Bild der Startseite, "<" und "&" kodiert */
const INITIAL = ['/api/summary', '/api/solar-share', '/api/meta'];
function initialData(path) {
  if (path !== '/') {
    return '';
  }
  const json = JSON.stringify(Object.fromEntries(INITIAL.map((url) => [url, API[url]])));
  return `<script type="application/json" id="initial-data">${json.replace(/</g, '\\u003C').replace(/&/g, '\\u0026')}</script>`;
}

function shell(path) {
  const bare = path === '/widget' || path === '/kiosk';
  const themeScript = bare
    ? `var theme = new URLSearchParams(window.location.search).get('theme');
      theme = theme === 'hell' ? 'light' : theme === 'dunkel' ? 'dark' : (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');`
    : `var theme; try { theme = localStorage.getItem('singoldstrom-theme'); } catch (e) {}
      if (theme !== 'light' && theme !== 'dark') { theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; }`;
  return `<!DOCTYPE html>
<html lang="de" data-center="48.1789,10.7578">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <script>(function () { ${themeScript} document.documentElement.setAttribute('data-theme', theme); })();</script>
    <title>SingoldStrom</title>
    <meta name="description" content="Testserver für SingoldStrom: der Vite-Build mit festen Beispieldaten.">
    <meta name="theme-color" content="#1B2A5E">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    ${bare ? '<meta name="robots" content="noindex">' : '<link rel="manifest" href="/manifest.webmanifest">'}
    ${initialData(path)}
    ${assetTags()}
</head>
<body>
    <div id="app"></div>
</body>
</html>`;
}

/** Datei unterhalb von root, oder null (auch bei Pfaden, die aus root herausführen) */
function fileIn(root, relative) {
  const file = normalize(join(root, relative));
  return file.startsWith(root) && existsSync(file) && statSync(file).isFile() ? file : null;
}

function sendFile(response, file, cacheControl) {
  response.writeHead(200, { 'Content-Type': TYPES[extname(file)] ?? 'application/octet-stream', 'Cache-Control': cacheControl });
  createReadStream(file).pipe(response);
}

createServer((request, response) => {
  const path = decodeURIComponent(new URL(request.url ?? '/', 'http://localhost').pathname);

  if (path.startsWith('/api/')) {
    const known = path in API;
    response.writeHead(known ? 200 : 404, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store' });
    response.end(JSON.stringify(known ? API[path] : { error: 'Not found' }));
    return;
  }
  if (path.startsWith('/tiles/')) {
    response.writeHead(200, { 'Content-Type': 'image/png', 'Cache-Control': 'public, max-age=86400' });
    response.end(TILE);
    return;
  }
  if (path.startsWith('/build/')) {
    const file = fileIn(buildDir, path.slice('/build/'.length));
    if (file) {
      // Dateinamen tragen einen Hash, wie auf dem Server (public/.htaccess)
      sendFile(response, file, 'public, max-age=31536000, immutable');
    } else {
      response.writeHead(404).end();
    }
    return;
  }
  const asset = path === '/' ? null : fileIn(publicDir, path.slice(1));
  if (asset && extname(asset) !== '.php') {
    sendFile(response, asset, 'no-cache');
    return;
  }
  response.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'public, max-age=300' });
  response.end(shell(path.replace(/\/+$/, '') || '/'));
}).listen(port, () => {
  console.log(`SingoldStrom-Testserver auf http://127.0.0.1:${port}`);
});
