import type { Generation } from '../../api/types';
import { clockTime } from '../../lib/format';

export interface DayRow {
  /** „HH:MM“ lokale Zeit */
  slot: string;
  today: number | null;
  forecast: number | null;
  yesterday: number | null;
  /** Wasserkraft, geschätzt aus Abflusspegeln; nur Ist-Werte */
  hydro: number | null;
}

/**
 * Baut die Chart-Zeilen über die Uhrzeit des Tages. Der Prognoseteil beginnt am letzten Ist-Wert,
 * damit die gestrichelte Linie an der Fläche anschließt. Zeitumstellungstage funktionieren, weil
 * über „HH:MM“ und nicht über den Index zusammengeführt wird. Wasserkraft wird über dieselbe Uhrzeit
 * dazugelegt und bringt eigene Zeilen mit, wo die Sonne keine hat (nachts).
 */
export function buildDayRows(generation: Generation, hydro: readonly { time: string; kw: number }[] = []): DayRow[] {
  const rows = new Map<string, DayRow>();
  const row = (slot: string): DayRow => {
    const existing = rows.get(slot);
    if (existing) {
      return existing;
    }
    const created: DayRow = { slot, today: null, forecast: null, yesterday: null, hydro: null };
    rows.set(slot, created);
    return created;
  };

  let lastActual: DayRow | null = null;
  for (const point of generation.points) {
    const current = row(clockTime(point.time));
    if (point.forecast) {
      current.forecast = point.kw;
    } else {
      current.today = point.kw;
      lastActual = current;
    }
  }
  if (lastActual && generation.points.some((point) => point.forecast)) {
    lastActual.forecast = lastActual.today;
  }

  for (const point of generation.previous) {
    row(clockTime(point.time)).yesterday = point.kw;
  }

  for (const point of hydro) {
    row(clockTime(point.time)).hydro = point.kw;
  }

  return [...rows.values()].sort((a, b) => a.slot.localeCompare(b.slot));
}

/** Letzter Ist-Zeitpunkt („jetzt“-Marker) */
export function nowSlot(generation: Generation): string | null {
  const actual = generation.points.filter((point) => !point.forecast);
  const last = actual[actual.length - 1];
  return last ? clockTime(last.time) : null;
}
