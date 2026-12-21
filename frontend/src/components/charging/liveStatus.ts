import type { ChargePointStatus, ChargingLive, ChargingLiveSource, ChargingStations } from '../../api/types';

export type LiveLevel = 'available' | 'occupied' | 'inactive';

export const STATUS_LABEL: Record<ChargePointStatus, string> = {
  available: 'frei',
  occupied: 'belegt',
  outOfService: 'außer Betrieb',
  unknown: 'unbekannt',
};

/** Farbe des Markers: frei vor belegt vor allem anderen */
export function liveLevel(live: ChargingLive | null): LiveLevel | null {
  if (!live) return null;
  if (live.available > 0) return 'available';
  if (live.occupied > 0) return 'occupied';
  return 'inactive';
}

export function minutesSince(iso: string, now: Date): number {
  return Math.max(0, Math.floor((now.getTime() - new Date(iso).getTime()) / 60_000));
}

/** Ohne erfolgreichen Abruf in den letzten 30 Minuten zeigt die Seite keinen Live-Status mehr an */
export function isLiveStale(source: ChargingLiveSource, now: Date, maxMinutes = 30): boolean {
  return source.fetchedAt === null || minutesSince(source.fetchedAt, now) > maxMinutes;
}

/** Ein einzelner Standort, der seit 30 Minuten in keinem Abruf mehr vorkam, auch wenn der Abruf selbst läuft */
export function isStationStale(live: ChargingLive, now: Date, maxMinutes = 30): boolean {
  return minutesSince(live.fetchedAt, now) > maxMinutes;
}

const DAY = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'Europe/Berlin' });
const TIME = new Intl.DateTimeFormat('de-DE', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Berlin' });
const SHORT_DATE = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit', timeZone: 'Europe/Berlin' });

/** „frei seit 08:05 Uhr“ für heute, „belegt seit 18.12.“ für frühere Tage */
export function sinceText(status: ChargePointStatus, since: string | null, now: Date): string {
  const label = STATUS_LABEL[status];
  if (since === null) return label;
  const date = new Date(since);
  return DAY.format(date) === DAY.format(now) ? `${label} seit ${TIME.format(date)} Uhr` : `${label} seit ${SHORT_DATE.format(date)}`;
}

/** Meldet der Betreiber mehr Ladepunkte als das Register kennt, zählt der Standort mit der höheren Zahl */
export function livePointCount(stations: ChargingStations): { live: number; total: number } {
  let live = 0;
  let total = 0;
  for (const { properties } of stations.features) {
    const points = properties.live
      ? properties.live.available + properties.live.occupied + properties.live.outOfService + properties.live.unknown
      : 0;
    live += points;
    total += Math.max(properties.chargePoints, points);
  }
  return { live, total };
}
