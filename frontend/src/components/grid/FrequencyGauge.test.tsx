import { describe, expect, it } from 'vitest';
import { needleAngle } from './FrequencyGauge';

const scale = { minHz: 49.8, maxHz: 50.2, normalMhz: 20, fullReserveMhz: 200 };

describe('needleAngle', () => {
  it('points straight up at the middle of the scale', () => {
    expect(needleAngle(50, scale)).toBe(0);
  });

  it('is linear between the ends', () => {
    expect(needleAngle(49.8, scale)).toBe(-90);
    expect(needleAngle(50.2, scale)).toBe(90);
    expect(needleAngle(50.1, scale)).toBeCloseTo(45, 5);
  });

  it('clamps at the ends of the scale', () => {
    expect(needleAngle(49.5, scale)).toBe(-90);
    expect(needleAngle(51, scale)).toBe(90);
  });
});
