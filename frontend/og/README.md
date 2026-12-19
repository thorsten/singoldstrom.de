# Open-Graph-Bild

`og-image.html` ist die Vorlage für `public/og-image.png` (1200 × 630 px, mit den selbst gehosteten Schriften).
Neu rendern, z. B. mit Chromium headless:

```
chromium --headless --hide-scrollbars --window-size=1200,630 --screenshot=public/og-image.png frontend/og/og-image.html
```

`public/apple-touch-icon.png` (180 × 180) ist `public/favicon.svg` in Rastergröße.

PWA-Icons (siehe `public/manifest.webmanifest`):

```
chromium --headless --hide-scrollbars --default-background-color=00000000 --window-size=192,192 --screenshot=public/icon-192.png public/favicon.svg
chromium --headless --hide-scrollbars --default-background-color=00000000 --window-size=512,512 --screenshot=public/icon-512.png public/favicon.svg
chromium --headless --hide-scrollbars --window-size=512,512 --screenshot=public/icon-maskable-512.png frontend/og/icon-maskable.html
```
