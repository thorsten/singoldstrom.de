import type { Records } from '../../api/types';

const LABEL: Record<Records['today']['records'][number], string> = {
  bestDay: 'ertragsreichster Tag',
  peak: 'höchste Leistung',
  longestGreen: 'längste grüne Phase',
};

/** Hinweis auf der Startseite, wenn heute ein Rekord fällt (vorläufig, der Tag läuft noch) */
export function RecordHint({ records }: { records: Records }) {
  const today = records.today.records;
  if (today.length === 0) {
    return null;
  }

  return (
    <div className="container-page mt-8">
      <p role="status" className="card flex flex-wrap items-center gap-x-3 gap-y-1">
        <strong>Neuer Rekord heute:</strong>
        <span>{today.map((key) => LABEL[key]).join(', ')} (vorläufig, der Tag läuft noch).</span>
        <a href="/rekorde" className="underline">
          Alle Rekorde
        </a>
      </p>
    </div>
  );
}
