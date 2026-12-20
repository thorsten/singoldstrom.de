import { useEffect } from 'react';
import type { Theme } from '../theme/theme';

/**
 * Farbschema für Widget und Kiosk: theme=hell oder theme=dunkel in der Adresse, alles andere folgt dem System.
 * Muss zum Inline-Script für diese Ansichten in templates/app.html.twig passen.
 */
export function themeFromQuery(search: string, prefersDark: boolean): Theme {
  const value = new URLSearchParams(search).get('theme');
  if (value === 'hell') {
    return 'light';
  }
  if (value === 'dunkel') {
    return 'dark';
  }
  return prefersDark ? 'dark' : 'light';
}

/** Setzt data-theme aus der Adresse und folgt dem System, solange kein festes Schema gewählt ist. Kein lokaler Speicher. */
export function useBareTheme(): void {
  useEffect(() => {
    const media = window.matchMedia('(prefers-color-scheme: dark)');
    const apply = (prefersDark: boolean): void =>
      document.documentElement.setAttribute('data-theme', themeFromQuery(window.location.search, prefersDark));
    const onChange = (event: MediaQueryListEvent): void => apply(event.matches);

    apply(media.matches);
    media.addEventListener('change', onChange);
    return () => media.removeEventListener('change', onChange);
  }, []);
}
