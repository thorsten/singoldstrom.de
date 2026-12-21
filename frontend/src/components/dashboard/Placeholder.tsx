/**
 * Lade- und Fehlerzustand einer Sektion. minHeight: Tailwind-Klassen für die Mindesthöhe, wenn der Inhalt deutlich höher
 * wird als die üblichen 288 px (sonst rutscht beim Eintreffen der Daten alles darunter weg).
 */
export function Placeholder({
  state,
  label,
  dark = false,
  minHeight = 'min-h-72',
}: {
  state: 'loading' | 'error';
  label: string;
  dark?: boolean;
  minHeight?: string;
}) {
  return (
    <div
      role={state === 'error' ? 'alert' : 'status'}
      className={`flex ${minHeight} items-center justify-center rounded-card p-6 text-sm ${dark ? 'bg-hero-chart text-hero-muted' : 'card text-muted'}`}
    >
      {state === 'loading' ? `${label} wird geladen …` : `${label} konnte nicht geladen werden.`}
    </div>
  );
}
