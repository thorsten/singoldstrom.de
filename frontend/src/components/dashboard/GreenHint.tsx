/** Hinweisband „grün laden“: nur sichtbar, wenn die Schätzung über dem Schwellwert liegt */
export function GreenHint() {
  return (
    <section aria-label="Jetzt grün laden" className="container-page mt-8">
      <div className="flex flex-wrap items-center justify-between gap-4 rounded-card bg-hint px-6 py-4 text-hint-text">
        <p className="flex items-center gap-3">
          <svg aria-hidden="true" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" className="shrink-0 text-hint-icon">
            <circle cx="12" cy="12" r="4.5" />
            <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" strokeLinecap="round" />
          </svg>
          <span>
            <strong className="font-semibold">Jetzt grün laden:</strong> Die Solaranlagen der Stadt liefern gerade besonders viel Strom.
          </span>
        </p>
        <a href="/ladesaeulen" className="inline-flex min-h-11 items-center rounded-full bg-btn px-5 font-semibold text-btn-text">
          Zu den Ladesäulen
        </a>
      </div>
    </section>
  );
}
