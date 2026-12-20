import type { Generation, GridForecast } from '../../api/types';
import { clockTime } from '../../lib/format';

export interface DayRow {
  /** „HH:MM“ lokale Zeit */
  slot: string;
  today: number | null;
  forecast: number | null;
  yesterday: number | null;
  /** Solarprognose Deutschland als Anteil ihres Tageshöchstwerts (0–1) */
  germanySolar: number | null;
  /** Lastprognose Deutschland als Anteil ihres Tageshöchstwerts (0–1) */
  germanyLoad: number | null;
}

/**
 * Baut die Chart-Zeilen über die Uhrzeit des Tages. Der Prognoseteil beginnt am letzten Ist-Wert,
 * damit die gestrichelte Linie an der Fläche anschließt. Zeitumstellungstage funktionieren, weil
 * über „HH:MM“ und nicht über den Index zusammengeführt wird.
 *
 * Die Prognose für Deutschland liegt in Gigawatt, die Stadt in Kilowatt: Jede deutsche Reihe wird deshalb auf ihren
 * eigenen Tageshöchstwert bezogen. Eine Reihe ohne positiven Höchstwert (nachts, Abruf ohne Werte) bleibt leer.
 */
export function buildDayRows(generation: Generation, forecast?: GridForecast | null): DayRow[] {
  const rows = new Map<string, DayRow>();
  const row = (slot: string): DayRow => {
    const existing = rows.get(slot);
    if (existing) {
      return existing;
    }
    const created: DayRow = { slot, today: null, forecast: null, yesterday: null, germanySolar: null, germanyLoad: null };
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

  const points = forecast?.points ?? [];
  const solarMax = Math.max(0, ...points.map((point) => point.solarMw ?? 0));
  const loadMax = Math.max(0, ...points.map((point) => point.loadMw ?? 0));
  for (const point of points) {
    const solar = share(point.solarMw, solarMax);
    const load = share(point.loadMw, loadMax);
    if (solar === null && load === null) {
      continue;
    }
    const current = row(clockTime(point.time));
    current.germanySolar = solar ?? current.germanySolar;
    current.germanyLoad = load ?? current.germanyLoad;
  }

  return [...rows.values()].sort((a, b) => a.slot.localeCompare(b.slot));
}

function share(value: number | null, max: number): number | null {
  return value === null || max <= 0 ? null : Math.max(0, value) / max;
}

/** Letzter Ist-Zeitpunkt („jetzt“-Marker) */
export function nowSlot(generation: Generation): string | null {
  const actual = generation.points.filter((point) => !point.forecast);
  const last = actual[actual.length - 1];
  return last ? clockTime(last.time) : null;
}
