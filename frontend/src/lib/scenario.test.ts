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

  it('gives the same result as before when no wind turbine is added', () => {
    const without = simulate({ ...base, kwp: 15, storageKwh: 100 });
    const withSeries = simulate({ ...base, kwp: 15, storageKwh: 100, windPerKw: [0.5, 0.5, 0.5, 0.5], windKw: 0 });
    expect(withSeries).toEqual(without);
    expect(without.windMwh).toBe(0);
  });

  it('wind covers the hours without sun', () => {
    const result = simulate({ ...base, kwp: 15, storageKwh: 0, windPerKw: [0.5, 0, 0, 0.25], windKw: 10 });
    // Stunde 1: 5 kWh Wind, Stunden 2 und 3: Sonne deckt 10, Stunde 4: 2,5 kWh Wind
    expect(result.coveredShare).toBeCloseTo((5 + 10 + 10 + 2.5) / 40);
    expect(result.balanceShare).toBeCloseTo((30 + 7.5) / 40);
    expect(result.windMwh).toBeCloseTo(0.0075);
    expect(result.pvMwh).toBeCloseTo(0.03);
  });

  it('wind surplus charges the storage like sun does', () => {
    const result = simulate({ ...base, pvPerKwp: [0, 0, 0, 0], kwp: 15, storageKwh: 100, windPerKw: [2, 0, 0, 0], windKw: 10 });
    // Stunde 1: 20 kWh Wind, 10 direkt, 10 × 0,9 = 9 geladen, 9 × 0,9 = 8,1 in Stunde 2 entladen
    expect(result.coveredShare).toBeCloseTo((10 + 8.1) / 40);
  });

  it('ignores a wind series without turbines and turbines without a series', () => {
    expect(simulate({ ...base, kwp: 15, storageKwh: 0, windKw: 10 }).windMwh).toBe(0);
  });

  it('reports monthly coverage', () => {
    expect(simulate({ ...base, kwp: 15, storageKwh: 0 }).monthlyCovered[0]).toBeCloseTo(0.5);
  });

  it('adds hydropower as a constant band to every hour', () => {
    const result = simulate({ year: 2025, pvPerKwp: [0, 0], consumptionKw: [10, 10], kwp: 0, storageKwh: 0, efficiency: 0.9, hydroKw: 4 });
    expect(result.hydroMwh).toBeCloseTo(0.008);
    expect(result.coveredShare).toBeCloseTo(0.4);
    expect(result.balanceShare).toBeCloseTo(0.4);
  });

  it('is unchanged without hydropower', () => {
    const input = { year: 2025, pvPerKwp: [1, 0], consumptionKw: [5, 5], kwp: 3, storageKwh: 0, efficiency: 0.9 };
    expect(simulate({ ...input, hydroKw: 0 })).toEqual(simulate(input));
    expect(simulate(input).hydroMwh).toBe(0);
    expect(simulate(input).coveredShare).toBeCloseTo(0.3);
  });

  it('lets surplus hydropower charge the storage', () => {
    const result = simulate({ year: 2025, pvPerKwp: [0, 0], consumptionKw: [0, 20], kwp: 0, storageKwh: 100, efficiency: 1, hydroKw: 10 });
    // Stunde 1: 10 kWh gespeichert; Stunde 2: 10 direkt und 10 aus dem Speicher
    expect(result.coveredShare).toBeCloseTo(1);
  });
});
