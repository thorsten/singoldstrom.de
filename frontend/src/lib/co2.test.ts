import { describe, expect, it } from 'vitest';
import { formatCo2 } from './co2';

describe('formatCo2', () => {
  it('rounds to whole tonnes from one tonne on', () => {
    expect(formatCo2(17_500, 400)).toBe('rund 7 t');
  });

  it('uses kilograms below one tonne, rounded to tens', () => {
    expect(formatCo2(1_130, 400)).toBe('rund 450 kg');
  });

  it('says less than 10 kg for tiny amounts', () => {
    expect(formatCo2(10, 400)).toBe('weniger als 10 kg');
  });
});
