import type { ReactNode } from 'react';
import { ProsePage } from './ProsePage';

function Section({ title, icon, children }: { title: string; icon: ReactNode; children: ReactNode }) {
  return (
    <section className="flex gap-4">
      <svg aria-hidden="true" viewBox="0 0 48 48" width="48" height="48" className="mt-4 shrink-0" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
        {icon}
      </svg>
      <div className="space-y-2">
        <h2>{title}</h2>
        {children}
      </div>
    </section>
  );
}

/** Erklärung in Leichter Sprache: kurze Sätze, ein Gedanke pro Satz. Noch nicht von einer Prüfgruppe gegengelesen. */
export function EasyLanguagePage() {
  return (
    <ProsePage title="Leichte Sprache">
      <Section title="Was ist Singoldstrom?" icon={<path d="M8 40V18l16-10 16 10v22H8Zm12 0V28h8v12" />}>
        <p>Singoldstrom ist eine Internet-Seite.</p>
        <p>Die Seite zeigt: So viel Strom kommt in Schwabmünchen von der Sonne.</p>
        <p>Die Seite ist von einem Bürger aus Schwabmünchen.</p>
        <p>Die Seite ist nicht von der Stadt.</p>
      </Section>
      <Section title="Strom von der Sonne" icon={<><circle cx="24" cy="24" r="8" /><path d="M24 4v6M24 38v6M4 24h6M38 24h6M10 10l4 4M34 34l4 4M38 10l-4 4M14 34l-4 4" /></>}>
        <p>Auf vielen Dächern sind Solar-Anlagen.</p>
        <p>Solar-Anlagen machen aus Sonnen-Licht Strom.</p>
        <p>Scheint die Sonne stark, gibt es viel Strom.</p>
        <p>In der Nacht gibt es keinen Strom von der Sonne.</p>
      </Section>
      <Section title="Was zeigt die große Zahl?" icon={<path d="M8 36h32M12 36V24M20 36V14M28 36V20M36 36V10" />}>
        <p>Oben auf der Start-Seite steht eine große Zahl.</p>
        <p>Die Zahl zeigt: So viel Strom machen alle Solar-Anlagen in Schwabmünchen gerade jetzt.</p>
        <p>
          Die Zahl ist in <strong>Kilowatt</strong>. Das ist eine Einheit für Strom. Ein Wasser-Kocher braucht etwa 2 Kilowatt.
        </p>
        <p>Die Zahl ändert sich alle 15 Minuten.</p>
      </Section>
      <Section title="Woher kommen die Zahlen?" icon={<path d="M10 8h20l8 8v24H10V8Zm20 0v8h8M16 24h16M16 31h16" />}>
        <p>Jede Solar-Anlage muss in eine Liste. Die Liste heißt Markt-Stamm-Daten-Register.</p>
        <p>Dort steht: So groß ist jede Anlage in Schwabmünchen.</p>
        <p>Wir wissen auch: So stark scheint die Sonne gerade. Das sagt uns ein Wetter-Dienst.</p>
        <p>Beides zusammen ergibt die Zahl.</p>
      </Section>
      <Section title="Das ist eine Schätzung" icon={<><circle cx="24" cy="24" r="16" /><path d="M19 19a5 5 0 1 1 7 4.6c-1.3.6-2 1.6-2 3V28M24 34v.5" /></>}>
        <p>Niemand misst den Strom von allen Anlagen.</p>
        <p>Darum rechnen wir. Das Ergebnis ist eine Schätzung.</p>
        <p>Die echte Zahl kann etwas größer oder kleiner sein.</p>
      </Section>
      <Section title="Wann ist eine gute Zeit für Strom?" icon={<><circle cx="24" cy="24" r="16" /><path d="M24 14v10l7 5" /></>}>
        <p>Manchmal gibt es viel Strom von Sonne und Wind. Dann ist Strom auch billiger.</p>
        <p>Die Seite zeigt diese Zeit. Sie heißt: Beste Zeit für Strom.</p>
        <p>Dann ist es gut, die Wasch-Maschine anzumachen. Oder das E-Auto zu laden.</p>
      </Section>
    </ProsePage>
  );
}
