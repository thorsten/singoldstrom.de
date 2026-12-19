/**
 * Registriert public/sw.js (installierbare PWA, offline lesbar). Nur im Build: im Vite-Dev-Server
 * würde der Service Worker veraltete Module aus dem Cache liefern.
 */
export function registerServiceWorker(enabled: boolean, nav: Navigator = navigator): void {
  if (!enabled || !('serviceWorker' in nav)) {
    return;
  }
  window.addEventListener('load', () => {
    nav.serviceWorker.register('/sw.js').catch(() => {
      // Ohne Service Worker läuft die Seite normal weiter, nur nicht offline
    });
  });
}
