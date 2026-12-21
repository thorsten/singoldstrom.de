import { describe, expect, it } from 'vitest';
import type { ChargingLive, ChargingStations } from '../../api/types';
import { isLiveStale, liveLevel, livePointCount, minutesSince, sinceText, STATUS_LABEL } from './liveStatus';

const live = (counts: Partial<ChargingLive>): ChargingLive => ({
  available: 0,
  occupied: 0,
  outOfService: 0,
  unknown: 0,
  points: [],
  fetchedAt: '2026-12-21T10:00:00+01:00',
  ...counts,
});

const NOW = new Date('2026-12-21T10:10:00+01:00');

describe('liveLevel', () => {
  it('is null without live data', () => expect(liveLevel(null)).toBeNull());
  it('is available when one point is free', () => expect(liveLevel(live({ available: 1, occupied: 3 }))).toBe('available'));
  it('is occupied when none is free and one is occupied', () => expect(liveLevel(live({ occupied: 1, outOfService: 1 }))).toBe('occupied'));
  it('is inactive otherwise', () => expect(liveLevel(live({ outOfService: 1, unknown: 1 }))).toBe('inactive'));
});

describe('isLiveStale', () => {
  it('is stale without any fetch', () => expect(isLiveStale({ name: 'MobiData BW', fetchedAt: null }, NOW)).toBe(true));
  it('is fresh at 30 minutes', () =>
    expect(isLiveStale({ name: 'MobiData BW', fetchedAt: '2026-12-21T09:40:00+01:00' }, NOW)).toBe(false));
  it('is stale after 30 minutes', () =>
    expect(isLiveStale({ name: 'MobiData BW', fetchedAt: '2026-12-21T09:39:00+01:00' }, NOW)).toBe(true));
});

describe('texts', () => {
  it('counts minutes', () => expect(minutesSince('2026-12-21T10:06:00+01:00', NOW)).toBe(4));
  it('labels status', () => expect(STATUS_LABEL.outOfService).toBe('außer Betrieb'));
  it('shows the time for today', () => expect(sinceText('available', '2026-12-21T08:05:00+01:00', NOW)).toBe('frei seit 08:05 Uhr'));
  it('shows the date for earlier days', () => expect(sinceText('occupied', '2026-12-18T23:47:00+01:00', NOW)).toBe('belegt seit 18.12.'));
  it('shows the label alone without time', () => expect(sinceText('unknown', null, NOW)).toBe('unbekannt'));
});

describe('livePointCount', () => {
  it('counts register points and those with live data', () => {
    const stations = {
      type: 'FeatureCollection',
      liveSource: { name: 'MobiData BW', fetchedAt: null },
      features: [
        { properties: { origin: 'register', chargePoints: 4, live: live({ available: 2 }) } },
        { properties: { origin: 'register', chargePoints: 2, live: null } },
        { properties: { origin: 'live', chargePoints: 3, live: live({ available: 3 }) } },
      ],
    } as unknown as ChargingStations;
    expect(livePointCount(stations)).toEqual({ live: 5, total: 9 });
  });

  it('never counts more live points than charge points', () => {
    // The operator reports three points where the register lists two
    const stations = {
      type: 'FeatureCollection',
      liveSource: { name: 'MobiData BW', fetchedAt: null },
      features: [{ properties: { origin: 'register', chargePoints: 2, live: live({ available: 2, occupied: 1 }) } }],
    } as unknown as ChargingStations;
    expect(livePointCount(stations)).toEqual({ live: 3, total: 3 });
  });
});
