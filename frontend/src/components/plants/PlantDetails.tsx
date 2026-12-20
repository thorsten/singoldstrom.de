import type { PlantFeature } from '../../api/types';
import { formatNumber, formatPower } from '../../lib/format';
import { KIND_LABELS } from './plantLayers';

const MONTH = new Intl.DateTimeFormat('de-DE', { month: 'long', year: 'numeric', timeZone: 'UTC' });

/** Popup und Listeneintrag: Typ, Leistung, Inbetriebnahme, Speicherdaten, Betreiber (nur Organisationen), MaStR-Link */
export function PlantDetails({ plant }: { plant: PlantFeature }) {
  const { kind, kw, kwh, commissioned, name, municipal, unitUrl } = plant.properties;

  return (
    <div className="space-y-0.5 text-sm">
      <p className="font-semibold">{KIND_LABELS[kind]}</p>
      <p>
        {formatPower(kw)}
        {kind === 'storage' && kwh !== null ? ` · ${formatNumber(kwh)} kWh nutzbar` : ''}
      </p>
      {commissioned ? <p>In Betrieb seit {MONTH.format(new Date(`${commissioned}-01T00:00:00Z`))}</p> : null}
      <p>Betreiber: {name ?? 'privat'}</p>
      {municipal ? <p>Anlage der Stadt</p> : null}
      <p>
        <a className="underline" href={unitUrl} target="_blank" rel="noopener noreferrer">
          Im Marktstammdatenregister ansehen
        </a>
      </p>
    </div>
  );
}
