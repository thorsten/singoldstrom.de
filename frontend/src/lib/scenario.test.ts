import { describe, expect, it } from 'vitest';
import { simulate } from './scenario';

const base = { year: 2025, pvPerKwp: [0, 1, 1, 0], consumptionKw: [10, 10, 10, 10], efficiency: 0.81 };

describe('simulate', () => {
  it('without storage covers min(pv, load) per hour', () => {
    const result = simulate({ ...base, kwp: 15, storageKwh: 0 });
    expect(result.balanceShare).toBeCloseTo(30 / 40);
    expect(result.coveredShare).toBeCloseTo(20 / 40);
    expect(result.pvMwh).toBeCloseTo(0.03);
  });

  it('storage shifts surplus into later hours with losses', () => {
    const result = simulate({ ...base, kwp: 15, storageKwh: 100 });
    // Überschuss 2 × 5 kWh, geladen 10 × 0,9 = 9, entladen 9 × 0,9 = 8,1 in Stunde 4
    expect(result.coveredShare).toBeCloseTo((20 + 8.1) / 40);
    expect(result.balanceShare).toBeCloseTo(30 / 40);
  });

  it('caps the storage at its capacity', () => {
    expect(simulate({ ...base, kwp: 15, storageKwh: 1 }).coveredShare).toBeCloseTo((20 + 0.9) / 40);
  });

  it('returns zero shares without load', () => {
    const result = simulate({ ...base, consumptionKw: [0, 0, 0, 0], kwp: 10, storageKwh: 10 });
    expect(result.coveredShare).toBe(0);
    expect(result.balanceShare).toBe(0);
  });

  it('reports monthly coverage', () => {
    expect(simulate({ ...base, kwp: 15, storageKwh: 0 }).monthlyCovered[0]).toBeCloseTo(0.5);
  });
});
