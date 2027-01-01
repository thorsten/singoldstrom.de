/** Ausklappbarer Kasten: Kalender-Abo der empfohlenen Zeitfenster; der Link öffnet die Kalender-App, die Adresse ist für Web-Kalender */
export function CalendarSubscribe({ origin }: { origin: string }) {
  const url = `${origin}/api/best-times.ics`;
  const webcal = url.replace(/^https?:/, 'webcal:');

  return (
    <details className="mt-4 rounded-tile bg-track p-4">
      <summary className="cursor-pointer font-semibold">Im Kalender abonnieren</summary>
      <div className="mt-3 space-y-3 text-sm">
        <p>Die empfohlenen Zeitfenster für heute und morgen als Termine im eigenen Kalender.</p>
        <p>
          <a href={webcal} className="inline-flex min-h-11 items-center rounded-full border border-line px-4 font-semibold">
            Kalender abonnieren
          </a>
        </p>
        <label className="block">
          Adresse für Google Kalender und Outlook
          <input readOnly value={url} className="mt-1 block w-full rounded border border-line bg-transparent px-2 py-1" onFocus={(event) => event.currentTarget.select()} />
        </label>
      </div>
    </details>
  );
}
