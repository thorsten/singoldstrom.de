import type { ChargingStationFeature } from '../../api/types';
import { formatDate, formatNumber } from '../../lib/format';
import { isStationStale, minutesSince, sinceText } from './liveStatus';

export function PowerBadge({ station }: { station: ChargingStationFeature }) {
  const fast = station.properties.type === 'fast';
  return (
    <span
      className={`inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums text-text ${fast ? 'bg-fast-soft' : 'bg-normal-soft'}`}
    >
      {formatNumber(station.properties.powerKw)} kW · {fast ? 'Schnell' : 'Normal'}
    </span>
  );
}

/** Live-Status je Ladepunkt; bei veralteten Daten nichts, damit kein alter Stand als aktuell erscheint */
function LiveDetails({ station, stale, now }: { station: ChargingStationFeature; stale: boolean; now: Date }) {
  const { live } = station.properties;
  if (live === null) {
    return <p className="text-muted">kein Live-Status</p>;
  }
  if (stale) {
    return null;
  }
  if (isStationStale(live, now)) {
    return <p className="text-muted">Live-Status veraltet</p>;
  }
  return (
    <>
      <ul aria-label="Status der Ladepunkte">
        {live.points.map((point, index) => (
          <li key={index}>
            {sinceText(point.status, point.since, now)}
            {point.powerKw !== null ? ` · ${formatNumber(point.powerKw)} kW` : ''}
          </li>
        ))}
      </ul>
      <p className="text-muted">Stand vor {formatNumber(minutesSince(live.fetchedAt, now))} Minuten</p>
    </>
  );
}

/** Inhalt von Popup und Listeneintrag; ohne live (Anlagenkarte) kein Live-Status */
export function StationDetails({ station, live }: { station: ChargingStationFeature; live?: { stale: boolean; now: Date } }) {
  const { properties } = station;
  return (
    <div className="space-y-1 text-sm">
      <p className="font-semibold">{properties.operator}</p>
      <p>{properties.postalCode === '' ? properties.street : `${properties.street}, ${properties.postalCode} ${properties.city}`}</p>
      <p>
        {formatNumber(properties.chargePoints)} {properties.chargePoints === 1 ? 'Ladepunkt' : 'Ladepunkte'}
        {properties.connectors.length > 0 ? ` · ${properties.connectors.join(', ')}` : ''}
      </p>
      {properties.commissionedAt ? <p className="text-muted">In Betrieb seit {formatDate(properties.commissionedAt)}</p> : null}
      {properties.origin === 'live' ? <p className="text-muted">Standort nur aus den Live-Daten, Lage gerundet</p> : null}
      {live ? <LiveDetails station={station} stale={live.stale} now={live.now} /> : null}
    </div>
  );
}
