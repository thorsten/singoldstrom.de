import type { EvShareSeries } from '../../api/types';
import { formatNumber } from '../../lib/format';

const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

function percent(share: number): string {
  return `${formatNumber(share, 1)} %`;
}

export function evShareSentence(series: EvShareSeries): string | null {
  const first = series.points[0];
  const last = series.points[series.points.length - 1];
  if (!first || !last) {
    return null;
  }
  const head = `${percent(last.share)} der Pkw in ${series.name} fahren elektrisch`;
  if (first === last) {
    return `${head}.`;
  }
  const [year, month] = first.period.split('-');
  const when = month === '01' ? `Anfang ${year}` : `im ${MONTHS[Number(month) - 1] ?? ''} ${year}`;
  return `${head}, ${when} waren es ${percent(first.share)}.`;
}
