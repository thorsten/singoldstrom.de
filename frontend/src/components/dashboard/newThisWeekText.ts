import type { LatestChanges } from '../../api/types';
import { formatDate, formatEnergy, formatNumber, formatPeak } from '../../lib/format';

function units(count: number, singular: string, plural: string): string {
  return `${formatNumber(count)} ${count === 1 ? singular : plural}`;
}

/** „Seit dem 10.12.2026: 12 neue Anlagen mit zusammen 84 kWp, …“; null, wenn es nichts zu vergleichen gibt */
export function newThisWeekText(changes: LatestChanges | null): string | null {
  if (changes === null) {
    return null;
  }
  const { pv, balcony, storage } = changes;
  const since = formatDate(changes.comparedTo);
  const parts: string[] = [];

  if (pv.added > 0) {
    let text = units(pv.added, 'neue Anlage', 'neue Anlagen');
    if (pv.addedKwp !== null) {
      text += ` mit zusammen ${formatPeak(pv.addedKwp)}`;
    }
    if (balcony.added > 0) {
      text += `, davon ${units(balcony.added, 'Balkonkraftwerk', 'Balkonkraftwerke')}`;
    }
    parts.push(`${text}.`);
  }
  if (storage.added > 0) {
    let text = units(storage.added, 'neuer Speicher', 'neue Speicher');
    if (storage.addedKwh !== null) {
      text += ` mit ${formatEnergy(storage.addedKwh)}`;
    }
    parts.push(pv.added > 0 ? `Dazu ${text}.` : `${text}.`);
  }
  if (pv.removed > 0) {
    const capacity = pv.removedKwp === null ? '' : ` mit ${formatPeak(pv.removedKwp)}`;
    parts.push(`${units(pv.removed, 'Anlage', 'Anlagen')}${capacity} außer Betrieb.`);
  }
  if (storage.removed > 0) {
    const capacity = storage.removedKwh === null ? '' : ` mit ${formatEnergy(storage.removedKwh)}`;
    parts.push(`${units(storage.removed, 'Speicher', 'Speicher')}${capacity} außer Betrieb.`);
  }

  return parts.length === 0 ? `Seit dem ${since} keine neuen Anlagen im Register.` : `Seit dem ${since}: ${parts.join(' ')}`;
}
