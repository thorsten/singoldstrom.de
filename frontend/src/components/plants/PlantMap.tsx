import 'leaflet/dist/leaflet.css';
import { CircleMarker, MapContainer, Popup, TileLayer } from 'react-leaflet';
import type { ChargingStationFeature, PlantFeature } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { StationDetails } from '../charging/StationDetails';
import { PlantDetails } from './PlantDetails';
import { layerColor, plantBounds, plantRadius } from './plantLayers';

const CENTER: [number, number] = [48.1789, 10.7578];

/**
 * Leaflet-Karte der Anlagen. Kacheln über den eigenen Proxy (/tiles), wie bei den Ladesäulen.
 * Der Ausschnitt passt sich beim Laden an alle Punkte an (Wasserkraft und Speicher liegen am Stadtrand).
 * Wird per React.lazy nachgeladen.
 */
export default function PlantMap({ plants, stations }: { plants: PlantFeature[]; stations: ChargingStationFeature[] }) {
  const colors = useThemeColors();
  const bounds = plantBounds(plants, stations);
  const view = bounds ? { bounds, boundsOptions: { padding: [24, 24] as [number, number], maxZoom: 15 } } : { center: CENTER, zoom: 13 };

  return (
    <MapContainer
      {...view}
      minZoom={11}
      maxZoom={18}
      maxBounds={[
        [48.1, 10.62],
        [48.26, 10.9],
      ]}
      scrollWheelZoom={false}
      className="sg-map h-full min-h-80 w-full rounded-tile"
      attributionControl
    >
      <TileLayer url="/tiles/{z}/{x}/{y}.png" attribution='© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' />
      {plants.map((plant) => {
        const [lon, lat] = plant.geometry.coordinates;
        return (
          <CircleMarker
            key={plant.id}
            center={[lat, lon]}
            radius={plantRadius(plant)}
            pathOptions={{ color: colors.surface, weight: 2, fillColor: layerColor(plant.properties.kind, colors), fillOpacity: 0.85 }}
          >
            <Popup>
              <PlantDetails plant={plant} />
            </Popup>
          </CircleMarker>
        );
      })}
      {stations.map((station) => {
        const [lon, lat] = station.geometry.coordinates;
        return (
          <CircleMarker
            key={station.id}
            center={[lat, lon]}
            radius={5}
            pathOptions={{ color: colors.surface, weight: 1, fillColor: layerColor('charging', colors), fillOpacity: 1 }}
          >
            <Popup>
              <StationDetails station={station} />
            </Popup>
          </CircleMarker>
        );
      })}
    </MapContainer>
  );
}
