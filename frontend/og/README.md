# Open-Graph-Bild

`og-image.html` ist die Vorlage für `public/og-image.png` (1200 × 630 px, mit den selbst gehosteten Schriften).
Neu rendern, z. B. mit Chromium headless:

```
chromium --headless --hide-scrollbars --window-size=1200,630 --screenshot=public/og-image.png frontend/og/og-image.html
```

## Vorschaubilder je Seite

Jede Seite hat ein eigenes Bild unter `public/og/<seite>.png`. Überschrift und Zeile stehen in `pages.json`; der Schlüssel
ist der Routenname aus `src/Controller/FrontendController.php`. Die Startseite, `/widget` und `/kiosk` nutzen
`public/og-image.png`. Nach einer Änderung an `pages.json` oder an der Vorlage alle Bilder neu rendern und einchecken:

```
node frontend/og/render.mjs
```

Chromium kommt aus `CHROME_PATH`, sonst aus dem `PATH`. Ein Test prüft, dass es zu jedem Eintrag genau ein Bild gibt und
jede Seite auf ein vorhandenes Bild zeigt.

`public/apple-touch-icon.png` (180 × 180) ist `public/favicon.svg` in Rastergröße.

PWA-Icons (siehe `public/manifest.webmanifest`):

```
chromium --headless --hide-scrollbars --default-background-color=00000000 --window-size=192,192 --screenshot=public/icon-192.png public/favicon.svg
chromium --headless --hide-scrollbars --default-background-color=00000000 --window-size=512,512 --screenshot=public/icon-512.png public/favicon.svg
chromium --headless --hide-scrollbars --window-size=512,512 --screenshot=public/icon-maskable-512.png frontend/og/icon-maskable.html
```
