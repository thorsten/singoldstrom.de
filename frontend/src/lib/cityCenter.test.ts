import { describe, expect, it } from 'vitest';
import { cityBounds, cityCenter } from './cityCenter';

describe('cityCenter', () => {
  it('reads the centre of the city from the shell', () => {
    document.documentElement.dataset.center = '50.5,11.25';

    expect(cityCenter()).toEqual([50.5, 11.25]);
    const [[south, west], [north, east]] = cityBounds();
    expect([south, north].map((value) => value.toFixed(4))).toEqual(['50.4200', '50.5800']);
    expect([west, east].map((value) => value.toFixed(4))).toEqual(['11.1100', '11.3900']);
  });
});
