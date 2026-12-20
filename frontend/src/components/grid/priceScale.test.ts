import { describe, expect, it } from 'vitest';
import { PRICE_NEGATIVE, PRICE_NONE, PRICE_STEPS, priceColor, priceThresholds } from './priceScale';

describe('priceColor', () => {
  it('gives missing and negative prices their own colours', () => {
    expect(priceColor(null, 30)).toBe(PRICE_NONE);
    expect(priceColor(-0.1, 30)).toBe(PRICE_NEGATIVE);
    expect(PRICE_STEPS).not.toContain(PRICE_NEGATIVE);
    expect(PRICE_STEPS).not.toContain(PRICE_NONE);
  });

  it('runs from the lightest to the darkest step', () => {
    expect(priceColor(0, 30)).toBe(PRICE_STEPS[0]);
    expect(priceColor(5.9, 30)).toBe(PRICE_STEPS[0]);
    expect(priceColor(6, 30)).toBe(PRICE_STEPS[1]);
    expect(priceColor(29.9, 30)).toBe(PRICE_STEPS[4]);
    expect(priceColor(30, 30)).toBe(PRICE_STEPS[4]);
  });

  it('copes with a maximum of zero or below', () => {
    expect(priceColor(0, 0)).toBe(PRICE_STEPS[0]);
    expect(priceColor(0, -3)).toBe(PRICE_STEPS[0]);
  });

  it('names the lower bound of every step', () => {
    expect(priceThresholds(30)).toEqual([0, 6, 12, 18, 24]);
  });
});
