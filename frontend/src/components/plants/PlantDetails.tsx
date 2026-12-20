import type { PlantFeature } from '../../api/types';
import { formatNumber, formatPower } from '../../lib/format';
import { FOSSIL_CHP_NOTE } from '../../lib/chp';
import { KIND_LABELS } from './plantLayers';

const MONTH = new Intl.DateTimeFormat('de-DE', { month: 'long', year: 'numeric', timeZone: 'UTC' });

/**
 * Popup und Listeneintrag: Typ, Leistung, Energieträger (Kraft-Wärme-Kopplung), Inbetriebnahme, Speicherdaten, Betreiber (nur
 * Organisationen), MaStR-Nummer
 */
export function PlantDetails({ plant }: { plant: PlantFeature }) {
  const { kind, kw, kwh, commissioned, name, municipal, fuel, renewable } = plant.properties;

  return (
    <div className="space-y-0.5 text-sm">
      <p className="font-semibold">{KIND_LABELS[kind]}</p>
      <p>
        {formatPower(kw)}
        {kind === 'storage' && kwh !== null ? ` · ${formatNumber(kwh)} kWh nutzbar` : ''}
      </p>
      {fuel !== null ? (
        <p>
          Energieträger: {fuel}
          {renewable === null ? '' : renewable ? ', erneuerbar' : ', nicht erneuerbar'}
        </p>
      ) : null}
      {kind === 'thermal' ? <p>Installierte Leistung, kein Live-Wert. {FOSSIL_CHP_NOTE}</p> : null}
      {commissioned ? <p>In Betrieb seit {MONTH.format(new Date(`${commissioned}-01T00:00:00Z`))}</p> : null}
      <p>Betreiber: {name ?? 'privat'}</p>
      {municipal ? <p>Anlage der Stadt</p> : null}
      <p>MaStR-Nr. {plant.id}</p>
    </div>
  );
}
