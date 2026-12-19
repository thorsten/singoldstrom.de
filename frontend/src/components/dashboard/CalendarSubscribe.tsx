/** Ausklappbarer Kasten: Kalender-Abo der empfohlenen Zeitfenster, ohne Konto, es wird nichts gespeichert */
export function CalendarSubscribe({ origin }: { origin: string }) {
  const url = `${origin}/api/best-times.ics`;
  const webcal = url.replace(/^https?:/, 'webcal:');

  return (
    <details className="mt-4 rounded-tile border border-line p-4">
      <summary className="cursor-pointer font-semibold">Im Kalender abonnieren</summary>
      <div className="mt-3 space-y-3 text-sm">
        <p>
          Die empfohlenen Zeitfenster für heute und morgen als Termine im eigenen Kalender. Ohne Konto, es wird nichts
          gespeichert.
        </p>
        <p>
          <a href={webcal} className="inline-flex min-h-11 items-center rounded-full bg-sun px-4 font-semibold text-[#0b1330]">
            Kalender abonnieren
          </a>
        </p>
        <label className="block">
          Adresse zum Kopieren
          <input readOnly value={url} className="mt-1 block w-full rounded border border-line bg-transparent px-2 py-1" onFocus={(event) => event.currentTarget.select()} />
        </label>
        <h3 className="font-semibold">iPhone und iPad</h3>
        <p>Auf „Kalender abonnieren“ tippen und „Abonnieren“ bestätigen.</p>
        <h3 className="font-semibold">Android (Google Kalender)</h3>
        <p>
          Am Computer calendar.google.com öffnen, links bei „Weitere Kalender“ auf „+“ und „Per URL“ klicken, die Adresse
          einfügen. Danach erscheint der Kalender auch in der App auf dem Handy.
        </p>
        <h3 className="font-semibold">Outlook</h3>
        <p>„Kalender hinzufügen“ → „Aus dem Internet abonnieren“ und die Adresse einfügen.</p>
        <p className="text-muted">Abonnierte Kalender aktualisieren sich je nach App alle paar Stunden bis einmal täglich.</p>
      </div>
    </details>
  );
}
