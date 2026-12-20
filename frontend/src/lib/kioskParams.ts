/** Ansichten des Kiosks in der Standardreihenfolge; die Schlüssel sind die Werte des Parameters „ansichten“ */
export const SLIDE_KEYS = ['jetzt', 'kurve', 'ausbau', 'mix', 'zeit', 'netz'] as const;
export type SlideKey = (typeof SLIDE_KEYS)[number];

/** Dauer je Ansicht in Sekunden */
export const KIOSK_SECONDS = { min: 10, max: 120, fallback: 20 } as const;

function isSlideKey(value: string): value is SlideKey {
  return (SLIDE_KEYS as readonly string[]).includes(value);
}

/**
 * Parameter des Kiosks aus der Adresse: „sekunden“ (ganze Zahl, auf 10 bis 120 begrenzt, sonst 20) und „ansichten“
 * (Auswahl und Reihenfolge; Unbekanntes und Doppeltes fällt weg, bleibt nichts übrig, gelten alle).
 */
export function parseKioskParams(search: string): { seconds: number; slides: SlideKey[] } {
  const params = new URLSearchParams(search);

  const raw = params.get('sekunden');
  const number = raw === null || raw.trim() === '' ? Number.NaN : Number(raw);
  const seconds = Number.isFinite(number)
    ? Math.min(KIOSK_SECONDS.max, Math.max(KIOSK_SECONDS.min, Math.trunc(number)))
    : KIOSK_SECONDS.fallback;

  const slides: SlideKey[] = [];
  for (const part of (params.get('ansichten') ?? '').split(',')) {
    const key = part.trim().toLowerCase();
    if (isSlideKey(key) && !slides.includes(key)) {
      slides.push(key);
    }
  }

  return { seconds, slides: slides.length > 0 ? slides : [...SLIDE_KEYS] };
}
