import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

const css = readFileSync(resolve(__dirname, 'app.css'), 'utf8');

/** Wert einer Variable im hellen (:root) bzw. dunklen ([data-theme='dark']) Block */
function token(name: string, theme: 'light' | 'dark'): string {
  const start = theme === 'dark' ? css.indexOf("[data-theme='dark'] {") : css.indexOf(':root');
  const block = css.slice(start, css.indexOf('}', start));
  const match = new RegExp(`${name}:\\s*(#[0-9a-fA-F]{6})`).exec(block);
  if (!match?.[1]) throw new Error(`${name} fehlt (${theme})`);
  return match[1].toLowerCase();
}

function luminance(hex: string): number {
  const [r, g, b] = [1, 3, 5].map((i) => {
    const c = parseInt(hex.slice(i, i + 2), 16) / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * (r ?? 0) + 0.7152 * (g ?? 0) + 0.0722 * (b ?? 0);
}

const contrast = (a: string, b: string): number => {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return ((hi ?? 0) + 0.05) / ((lo ?? 0) + 0.05);
};

describe('ring colours of the live charging status', () => {
  for (const theme of ['light', 'dark'] as const) {
    it(`stand out from the marker fill and the map in ${theme} mode`, () => {
      for (const ring of ['--sg-live-free', '--sg-live-busy']) {
        const colour = token(ring, theme);
        expect(colour).not.toBe(token('--sg-sun', theme));
        expect(colour).not.toBe(token('--sg-normal', theme));
        expect(contrast(colour, token('--sg-sun', theme))).toBeGreaterThan(1.3);
        expect(contrast(colour, token('--sg-surface', theme))).toBeGreaterThanOrEqual(3);
      }
      expect(token('--sg-live-free', theme)).not.toBe(token('--sg-live-busy', theme));
    });
  }
});

describe('line colours of the utilisation chart', () => {
  for (const theme of ['light', 'dark'] as const) {
    it(`reach 3:1 against the surface in ${theme} mode`, () => {
      for (const line of ['--sg-usage-fast', '--sg-normal']) {
        expect(contrast(token(line, theme), token('--sg-surface', theme))).toBeGreaterThanOrEqual(3);
      }
    });
  }
});
