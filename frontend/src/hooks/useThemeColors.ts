import { useEffect, useState } from 'react';

export type ThemeColors = Record<'sun' | 'bar' | 'teal' | 'heroMuted' | 'heroLine' | 'heroChart' | 'muted' | 'line' | 'text' | 'surface' | 'normal' | 'mapBiomass' | 'mapThermal' | 'mapWind' | 'heroGermanySolar' | 'heroGermanyLoad' | 'liveFree' | 'liveBusy' | 'usageFast', string>;

const VARIABLES: Record<keyof ThemeColors, string> = {
  sun: '--sg-sun',
  bar: '--sg-bar',
  teal: '--sg-teal',
  heroMuted: '--sg-hero-muted',
  heroLine: '--sg-hero-line',
  heroChart: '--sg-hero-chart',
  muted: '--sg-muted',
  line: '--sg-line',
  text: '--sg-text',
  surface: '--sg-surface',
  normal: '--sg-normal',
  mapBiomass: '--sg-map-biomass',
  mapThermal: '--sg-map-thermal',
  mapWind: '--sg-map-wind',
  heroGermanySolar: '--sg-hero-de-solar',
  heroGermanyLoad: '--sg-hero-de-load',
  liveFree: '--sg-live-free',
  liveBusy: '--sg-live-busy',
  usageFast: '--sg-usage-fast',
};

// Fallback, falls CSS nicht geladen ist (Tests): helle Werte aus DESIGN.md
const FALLBACK: ThemeColors = {
  sun: '#abc950',
  bar: '#273c82',
  teal: '#007976',
  heroMuted: '#c2cbe6',
  heroLine: '#3a4d92',
  heroChart: '#22336f',
  muted: '#4a5570',
  line: '#dce1ec',
  text: '#121a33',
  surface: '#ffffff',
  normal: '#0a69ce',
  mapBiomass: '#d6337f',
  mapThermal: '#f47230',
  mapWind: '#6a4ce2',
  heroGermanySolar: '#f47230',
  heroGermanyLoad: '#38bdf8',
  liveFree: '#5e8a1a',
  liveBusy: '#b07d00',
  usageFast: '#5e8a1a',
};

export function readThemeColors(): ThemeColors {
  const style = window.getComputedStyle(document.documentElement);
  const colors = { ...FALLBACK };
  for (const key of Object.keys(VARIABLES) as (keyof ThemeColors)[]) {
    const value = style.getPropertyValue(VARIABLES[key]).trim();
    if (value !== '') {
      colors[key] = value;
    }
  }
  return colors;
}

/** Chart-Farben aus den CSS-Variablen; wechseln mit, wenn data-theme umschaltet. */
export function useThemeColors(): ThemeColors {
  const [colors, setColors] = useState<ThemeColors>(readThemeColors);

  useEffect(() => {
    const observer = new MutationObserver(() => setColors(readThemeColors()));
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    return () => observer.disconnect();
  }, []);

  return colors;
}
