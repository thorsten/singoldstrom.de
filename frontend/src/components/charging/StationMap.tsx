import 'leaflet/dist/leaflet.css';
import { CircleMarker, MapContainer, Popup, TileLayer } from 'react-leaflet';
import type { ChargingStationFeature, ChargingUsageStation } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { isStationStale, liveLevel } from './liveStatus';
import { StationDetails } from './StationDetails';

const CENTER: [number, number] = [48.1789, 10.7578];

/**
 * Leaflet-Karte. Kacheln kommen über den eigenen Server (/tiles, siehe TileProxy), der Browser
 * spricht nie direkt mit OpenStreetMap. Wird per React.lazy nachgeladen.
 */
export default function StationMap({
  stations,
  usage = {},
  selected,
  onSelect,
  stale,
  now,
}: {
  stations: ChargingStationFeature[];
  usage?: Record<string, ChargingUsageStation>;
  selected: string | null;
  onSelect: (id: string) => void;
  stale: boolean;
  now: Date;
}) {
  const colors = useThemeColors();
  // Der Rand zeigt den Live-Status: grün frei, gelb belegt, grau außer Betrieb, unbekannt oder veraltet
  const ring = (station: ChargingStationFeature): string => {
    if (station.properties.live === null) return colors.surface;
    const { live } = station.properties;
    const level = stale || isStationStale(live, now) ? null : liveLevel(live);
    return level === 'available' ? colors.liveFree : level === 'occupied' ? colors.liveBusy : colors.muted;
  };

  return (
    <MapContainer
      center={CENTER}
      zoom={13}
      minZoom={11}
      maxZoom={18}
      maxBounds={[
        [48.1, 10.62],
        [48.26, 10.9],
      ]}
      className="sg-map h-full min-h-80 w-full rounded-tile"
      attributionControl
    >
      <TileLayer url="/tiles/{z}/{x}/{y}.png" attribution='© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' />
      {stations.map((station) => {
        const fast = station.properties.type === 'fast';
        const [lon, lat] = station.geometry.coordinates;
        return (
          <CircleMarker
            key={station.id}
            center={[lat, lon]}
            radius={fast ? 11 : 8}
            pathOptions={{
              color: ring(station),
              weight: selected === station.id ? 4 : station.properties.live ? 3 : 2,
              fillColor: fast ? colors.sun : colors.normal,
              fillOpacity: 1,
            }}
            eventHandlers={{ click: () => onSelect(station.id) }}
          >
            <Popup>
              <StationDetails station={station} live={{ stale, now }} usage={usage[station.id]} />
            </Popup>
          </CircleMarker>
        );
      })}
    </MapContainer>
  );
}
