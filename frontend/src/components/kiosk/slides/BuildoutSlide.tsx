import type { Summary } from '../../../api/types';
import { formatEnergy, formatNumber, formatPeak } from '../../../lib/format';
import { Figure, Slide } from './Slide';

export const BUILDOUT_TITLE = 'Ausbau in Schwabmünchen';

export function BuildoutSlide({ summary }: { summary: Summary }) {
  const { pv, storage, year } = summary;

  return (
    <Slide title={BUILDOUT_TITLE}>
      <dl className="grid grid-cols-2 gap-[5vmin]">
        <Figure label="Solaranlagen" value={formatNumber(pv.unitCount)} />
        <Figure label="Installierte Leistung" value={formatPeak(pv.installedKwp)} />
        <Figure label="Batteriespeicher" value={formatNumber(storage.unitCount)} detail={`${formatEnergy(storage.capacityKwh)} nutzbar`} />
        <Figure label={`Zubau ${year}`} value={`+ ${formatPeak(pv.addedKwpThisYear)}`} detail={`${formatNumber(pv.addedUnitsThisYear)} neue Anlagen`} />
      </dl>
    </Slide>
  );
}
