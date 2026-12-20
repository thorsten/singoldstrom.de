import { describe, expect, it } from 'vitest';
import { parseKioskParams, SLIDE_KEYS } from './kioskParams';

describe('parseKioskParams', () => {
  it.each([
    ['', 20],
    ['?sekunden=45', 45],
    ['?sekunden=abc', 20],
    ['?sekunden=', 20],
    ['?sekunden=0', 10],
    ['?sekunden=-5', 10],
    ['?sekunden=9999', 120],
    ['?sekunden=12.7', 12],
    ['?sekunden=1e3', 120],
    ['?sekunden=Infinity', 20],
    ['?sekunden=NaN', 20],
  ])('reads the interval from "%s"', (search, seconds) => {
    expect(parseKioskParams(search).seconds).toBe(seconds);
  });

  it('keeps the order and drops unknown and duplicate slides', () => {
    expect(parseKioskParams('?ansichten=netz,foo,jetzt,netz').slides).toEqual(['netz', 'jetzt']);
  });

  it('accepts spaces and capitals', () => {
    expect(parseKioskParams('?ansichten=Mix,%20zeit').slides).toEqual(['mix', 'zeit']);
  });

  it('falls back to all slides', () => {
    expect(parseKioskParams('').slides).toEqual([...SLIDE_KEYS]);
    expect(parseKioskParams('?ansichten=foo').slides).toEqual([...SLIDE_KEYS]);
    expect(parseKioskParams('?ansichten=').slides).toEqual([...SLIDE_KEYS]);
    expect(parseKioskParams('?ansichten=,,,').slides).toEqual([...SLIDE_KEYS]);
  });

  it('does not take keys of the object prototype for slides', () => {
    expect(parseKioskParams('?ansichten=constructor,toString,__proto__').slides).toEqual([...SLIDE_KEYS]);
  });
});
