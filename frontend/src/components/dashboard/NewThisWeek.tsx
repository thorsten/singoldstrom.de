import type { LatestChanges } from '../../api/types';
import { newThisWeekText } from './newThisWeekText';

/** Ein Satz zu Zu- und Abgängen seit dem vorigen MaStR-Import, nur zusammengefasst */
export function NewThisWeek({ changes }: { changes: LatestChanges | null }) {
  const text = newThisWeekText(changes);
  if (text === null) {
    return null;
  }

  return (
    <p className="mb-4 text-sm text-muted" data-testid="new-this-week">
      {text}{' '}
      <a href="/meine-anlage" className="underline">
        Meine Anlage fehlt?
      </a>
    </p>
  );
}
