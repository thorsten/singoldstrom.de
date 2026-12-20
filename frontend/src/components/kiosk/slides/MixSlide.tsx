import type { CityMix } from '../../../api/types';
import { formatPercent, formatPower } from '../../../lib/format';
import { CityMixChart } from '../../dashboard/CityMixCard';
import { Slide } from './Slide';

export const MIX_TITLE = 'Strommix der Stadt';

export function MixSlide({ mix }: { mix: CityMix }) {
  return (
    <Slide title={MIX_TITLE}>
      <p className="kiosk-text mb-[3vmin] text-muted">Installierte Leistung aller gemeldeten Anlagen, nicht die Erzeugung.</p>
      <div className="kiosk-zoom">
        <CityMixChart data={mix} />
      </div>
      {mix.solarNowKw !== null && mix.solarNowShareOfCapacity !== null ? (
        <p className="kiosk-text mt-[3vmin]">
          Die Sonne liefert gerade rund <strong>{formatPower(mix.solarNowKw)}</strong>, das sind {formatPercent(mix.solarNowShareOfCapacity)}{' '}
          der installierten Solarleistung.
        </p>
      ) : null}
    </Slide>
  );
}
