import { describe, expect, it } from 'vitest';
import { themeFromQuery } from './bareTheme';

describe('themeFromQuery', () => {
  it.each([
    ['?theme=hell', true, 'light'],
    ['?theme=dunkel', false, 'dark'],
    ['?theme=auto', true, 'dark'],
    ['?theme=auto', false, 'light'],
    ['', false, 'light'],
    ['', true, 'dark'],
    ['?theme=xyz', true, 'dark'],
    ['?theme=', false, 'light'],
    ['?sekunden=20&theme=hell', true, 'light'],
    ['?theme=HELL', true, 'dark'],
    ['?%E0%A4%A', true, 'dark'],
  ] as const)('reads the theme from "%s" (system dark: %s)', (search, prefersDark, expected) => {
    expect(themeFromQuery(search, prefersDark)).toBe(expected);
  });
});
