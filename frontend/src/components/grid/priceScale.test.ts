import { describe, expect, it } from 'vitest';
import { PRICE_COLORS, formatCents, levelColor, levelLabels, priceLevel } from './priceScale';

const STEPS = [0, 5, 10, 15, 20, 30];

describe('priceLevel', () => {
  it('has no level without a price', () => {
    expect(priceLevel(null, STEPS)).toBeNull();
  });

  it('puts negative prices into their own level', () => {
    expect(priceLevel(-0.1, STEPS)).toBe(0);
    expect(priceLevel(-50, STEPS)).toBe(0);
  });

  it('counts a bound to the upper level', () => {
    expect(priceLevel(0, STEPS)).toBe(1);
    expect(priceLevel(4.9, STEPS)).toBe(1);
    expect(priceLevel(5, STEPS)).toBe(2);
    expect(priceLevel(9.9, STEPS)).toBe(2);
    expect(priceLevel(10, STEPS)).toBe(3);
    expect(priceLevel(15, STEPS)).toBe(4);
    expect(priceLevel(20, STEPS)).toBe(5);
    expect(priceLevel(29.9, STEPS)).toBe(5);
    expect(priceLevel(30, STEPS)).toBe(6);
  });

  it('does not stretch with an outlier', () => {
    expect(priceLevel(99.4, STEPS)).toBe(6);
    expect(priceLevel(12, STEPS)).toBe(3);
  });
});

describe('levelColor', () => {
  it('has one colour per level of the configured steps', () => {
    expect(PRICE_COLORS).toHaveLength(STEPS.length + 1);
    expect(new Set(PRICE_COLORS).size).toBe(PRICE_COLORS.length);
    expect(levelColor(0)).toBe('var(--sg-price-0)');
    expect(levelColor(6)).toBe('var(--sg-price-6)');
  });

  it('stays inside the scale', () => {
    expect(levelColor(-1)).toBe('var(--sg-price-0)');
    expect(levelColor(9)).toBe('var(--sg-price-6)');
  });
});

describe('levelLabels', () => {
  it('names every level including the one below zero', () => {
    expect(levelLabels(STEPS)).toEqual(['unter 0 ct', '0–5 ct', '5–10 ct', '10–15 ct', '15–20 ct', '20–30 ct', 'ab 30 ct']);
  });

  it('formats fractions the German way and copes with no steps', () => {
    expect(levelLabels([0, 2.5])).toEqual(['unter 0 ct', '0–2,5 ct', 'ab 2,5 ct']);
    expect(levelLabels([])).toEqual([]);
  });
});

describe('formatCents', () => {
  it('uses a real minus sign and one decimal', () => {
    expect(formatCents(12.5)).toBe('12,5 ct/kWh');
    expect(formatCents(-4.2)).toBe('−4,2 ct/kWh');
    expect(formatCents(0)).toBe('0,0 ct/kWh');
  });
});
