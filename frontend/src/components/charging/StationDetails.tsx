import type { ChargingStationFeature, ChargingUsageStation } from '../../api/types';
import { formatDate, formatNumber } from '../../lib/format';
import { isStationStale, minutesSince, sinceText } from './liveStatus';
import { priceLines } from './priceText';
import { stationLines } from './usageText';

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

/** „Lindenweg, 86830 Schwabmünchen“; Standorte nur aus den Live-Daten haben keine Postleitzahl und manchmal keine Straße */
function addressLine(properties: ChargingStationFeature['properties']): string {
  if (properties.postalCode !== '') return `${properties.street}, ${properties.postalCode} ${properties.city}`;
  return properties.street === '' ? 'ohne Straßenangabe' : properties.street;
}

/**
 * Inhalt von Popup und Listeneintrag; ohne live (Anlagenkarte) kein Live-Status. heading="none", wenn der Betreiber
 * schon im Button des Listeneintrags steht.
 */
export function StationDetails({
  station,
  live,
  heading = 'text',
  usage,
}: {
  station: ChargingStationFeature;
  live?: { stale: boolean; now: Date };
  heading?: 'text' | 'none';
  /** Mittlere Auslastung; nur für Standorte aus dem Register, nie für Standorte nur aus den Live-Daten */
  usage?: ChargingUsageStation | undefined;
}) {
  const { properties } = station;
  return (
    <div className="space-y-1 text-sm">
      {heading === 'text' ? <p className="font-semibold">{properties.operator}</p> : null}
      <p>{addressLine(properties)}</p>
      <p>
        {formatNumber(properties.chargePoints)} {properties.chargePoints === 1 ? 'Ladepunkt' : 'Ladepunkte'}
        {properties.connectors.length > 0 ? ` · ${properties.connectors.join(', ')}` : ''}
      </p>
      {properties.commissionedAt ? <p className="text-muted">In Betrieb seit {formatDate(properties.commissionedAt)}</p> : null}
      {properties.origin === 'live' ? <p className="text-muted">Standort nur aus den Live-Daten, Lage gerundet</p> : null}
      {live ? <LiveDetails station={station} stale={live.stale} now={live.now} /> : null}
      {usage && properties.origin === 'register' ? stationLines(usage).map((line) => <p key={line}>{line}</p>) : null}
      {/* Der Preis hängt nicht am 10-Minuten-Abruf und steht deshalb auch bei veraltetem Live-Status */}
      {live
        ? priceLines(properties.live?.points ?? []).map((line) => (
            <p key={line.text}>
              {line.text}
              <span className="block text-muted">{line.note}</span>
            </p>
          ))
        : null}
    </div>
  );
}
