import type { ReviewYears } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { berlinMonth } from '../review/reviewText';

const BERLIN_YEAR = new Intl.DateTimeFormat('en-US', { year: 'numeric', timeZone: 'Europe/Berlin' });

/** Im Januar: Hinweis auf den Rückblick des Vorjahres, sobald er vorliegt */
export function ReviewTeaser({ now = new Date() }: { now?: Date }) {
  // Immer laden, damit die Hook-Reihenfolge stabil bleibt; die Antwort ist klein und gecacht
  const years = useApi<ReviewYears>('/api/review');
  const last = Number(BERLIN_YEAR.format(now)) - 1;
  if (berlinMonth(now) !== 1 || years.status !== 'ok' || !years.data.years.includes(last)) {
    return null;
  }

  return (
    <div className="container-page mt-8">
      <a href={`/rueckblick/${last}`} className="card block font-semibold underline">
        Rückblick {last}: So viel Sonnenstrom hat Schwabmünchen im vergangenen Jahr erzeugt
      </a>
    </div>
  );
}
