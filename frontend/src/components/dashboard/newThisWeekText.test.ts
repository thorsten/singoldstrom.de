import { describe, expect, it } from 'vitest';
import type { LatestChanges } from '../../api/types';
import { latestChanges } from '../../test/fixtures';
import { newThisWeekText } from './newThisWeekText';

const none: LatestChanges = {
  ...latestChanges,
  pv: { added: 0, addedKwp: null, removed: 0, removedKwp: null },
  balcony: { added: 0, addedKwp: null },
  storage: { added: 0, addedKwh: null, removed: 0, removedKwh: null },
};

describe('newThisWeekText', () => {
  it('returns null without changes', () => {
    expect(newThisWeekText(null)).toBeNull();
  });

  it('builds the full sentence', () => {
    expect(newThisWeekText(latestChanges)).toBe(
      'Seit dem 10.12.2026: 12 neue Anlagen mit zusammen 84 kWp, davon 5 Balkonkraftwerke. Dazu 7 neue Speicher mit 63 kWh. 2 Anlagen außer Betrieb.',
    );
  });

  it('says so when nothing changed', () => {
    expect(newThisWeekText(none)).toBe('Seit dem 10.12.2026 keine neuen Anlagen im Register.');
  });

  it('uses the singular', () => {
    expect(
      newThisWeekText({
        ...none,
        pv: { added: 1, addedKwp: null, removed: 1, removedKwp: null },
        balcony: { added: 1, addedKwp: null },
        storage: { added: 1, addedKwh: null, removed: 1, removedKwh: null },
      }),
    ).toBe('Seit dem 10.12.2026: 1 neue Anlage, davon 1 Balkonkraftwerk. Dazu 1 neuer Speicher. 1 Anlage außer Betrieb. 1 Speicher außer Betrieb.');
  });

  it('leaves out capacities the API withheld', () => {
    expect(newThisWeekText({ ...none, pv: { added: 2, addedKwp: null, removed: 0, removedKwp: null } })).toBe(
      'Seit dem 10.12.2026: 2 neue Anlagen.',
    );
  });

  it('starts with storage when no solar unit was added', () => {
    expect(newThisWeekText({ ...none, storage: { added: 3, addedKwh: 21, removed: 0, removedKwh: null } })).toBe(
      'Seit dem 10.12.2026: 3 neue Speicher mit 21 kWh.',
    );
  });

  it('shows removals with capacity for large groups', () => {
    expect(
      newThisWeekText({
        ...none,
        pv: { added: 0, addedKwp: null, removed: 4, removedKwp: 31.5 },
        storage: { added: 0, addedKwh: null, removed: 3, removedKwh: 30 },
      }),
    ).toBe('Seit dem 10.12.2026: 4 Anlagen mit 32 kWp außer Betrieb. 3 Speicher mit 30 kWh außer Betrieb.');
  });

  it('formats large numbers the German way', () => {
    expect(newThisWeekText({ ...none, pv: { added: 1250, addedKwp: 1234.5, removed: 0, removedKwp: null } })).toBe(
      'Seit dem 10.12.2026: 1.250 neue Anlagen mit zusammen 1,2 MWp.',
    );
  });
});
