import type { Summary } from '../../../api/types';
import { formatEnergy, formatPercent, formatPower } from '../../../lib/format';
import { Figure, Slide } from './Slide';

export const NOW_TITLE = 'Schwabmünchen erzeugt gerade';

export function NowSlide({ summary }: { summary: Summary }) {
  const { live, consumption } = summary;

  return (
    <Slide title={NOW_TITLE}>
      <p className="kiosk-display font-display font-semibold tabular-nums">{formatPower(live.currentKw)}</p>
      <dl className="mt-[4vmin] grid grid-cols-2 gap-[4vmin]">
        <Figure label="Eigenversorgung jetzt" value={consumption.shareNow === null ? '–' : formatPercent(consumption.shareNow)} />
        <Figure label="Heute bisher" value={formatEnergy(live.todayKwhSoFar)} detail={`Prognose für heute: ${formatEnergy(live.todayKwhForecast)}`} />
      </dl>
    </Slide>
  );
}
