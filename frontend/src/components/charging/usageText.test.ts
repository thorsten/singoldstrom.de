import { describe, expect, it } from 'vitest';
import { groupSentence, stationLines } from './usageText';

const HOURS = Array.from({ length: 24 }, () => null);

describe('groupSentence', () => {
  it('names occupancy and availability of the fast chargers', () => {
    expect(groupSentence('fast', { occupancy: 0.18, availability: 0.97, hours: HOURS })).toBe(
      'Schnelllader sind im Schnitt zu 18 % belegt und an 97 % der Zeit betriebsbereit.',
    );
  });

  it('names the normal chargers', () => {
    expect(groupSentence('normal', { occupancy: 0.09, availability: 1, hours: HOURS })).toBe(
      'Normallader sind im Schnitt zu 9 % belegt und an 100 % der Zeit betriebsbereit.',
    );
  });

  it('leaves out a figure that is not known', () => {
    // Die ganze Zeit außer Betrieb: keine nutzbare Zeit, also keine Auslastung
    expect(groupSentence('fast', { occupancy: null, availability: 0, hours: HOURS })).toBe('Schnelllader sind an 0 % der Zeit betriebsbereit.');
  });
});

describe('stationLines', () => {
  it('names occupancy and the busiest hour', () => {
    expect(stationLines({ occupancy: 0.21, availability: 0.98, busiestHour: 17 })).toEqual(['Im Schnitt zu 21 % belegt, am vollsten gegen 17 Uhr']);
  });

  it('leaves out the hour when the station was never occupied', () => {
    expect(stationLines({ occupancy: 0, availability: 1, busiestHour: null })).toEqual(['Im Schnitt zu 0 % belegt']);
  });

  it('adds the availability below 95 %', () => {
    expect(stationLines({ occupancy: 0.21, availability: 0.88, busiestHour: 8 })).toEqual([
      'Im Schnitt zu 21 % belegt, am vollsten gegen 8 Uhr',
      'an 88 % der Zeit betriebsbereit',
    ]);
  });

  it('shows only the availability without usable time', () => {
    expect(stationLines({ occupancy: null, availability: 0, busiestHour: null })).toEqual(['an 0 % der Zeit betriebsbereit']);
  });
});
