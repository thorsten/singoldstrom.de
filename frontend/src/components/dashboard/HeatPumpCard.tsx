import type { HeatPump, HeatPumpDay } from '../../api/types';
import { formatNumber } from '../../lib/format';
import { berlinMonth } from '../review/reviewText';

const MONTH = new Intl.DateTimeFormat('de-DE', { month: 'long', timeZone: 'UTC' });

/** Oktober bis März: Wärmepumpen-Wetter steht oben auf der Startseite */
export function isHeatingSeason(date: Date): boolean {
  const month = berlinMonth(date);
  return month >= 10 || month <= 3;
}

/** Richtwerte für Luft-Wasser-Wärmepumpen heute und morgen, dazu die Gradtagzahl des Monats */
export function HeatPumpCard({ data }: { data: HeatPump }) {
  if (data.today === null && data.tomorrow === null) {
    return null;
  }
  const month = data.monthToDate;

  return (
    <section aria-labelledby="heat-pump-heading" className="card">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="heat-pump-heading" className="text-h2 font-semibold">
          Wärmepumpen-Wetter
        </h2>
        <a className="text-sm text-muted underline" href="/ueber#waermepumpen">
          Richtwert
        </a>
      </div>
      <p className="mt-2 text-muted">Wie viel Wärme eine Luft-Wasser-Wärmepumpe aus einer Kilowattstunde Strom macht (COP).</p>
      <div className="mt-4 grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-2">
        {data.today ? <DayColumn label="Heute" day={data.today} /> : null}
        {data.tomorrow ? <DayColumn label="Morgen" day={data.tomorrow} /> : null}
      </div>
      {month ? (
        <p className="mt-4">
          {MONTH.format(new Date(`${month.to}T00:00:00Z`))} bisher: {formatNumber(month.degreeDays)} Gradtage
          {month.changePercent !== null && Math.round(month.changePercent) !== 0
            ? `, ${formatNumber(Math.abs(month.changePercent))} % ${month.changePercent > 0 ? 'mehr' : 'weniger'} als im Vorjahr`
            : ''}
        </p>
      ) : null}
    </section>
  );
}

function DayColumn({ label, day }: { label: string; day: HeatPumpDay }) {
  return (
    <div role="group" aria-label={label} className="rounded-card border border-line p-4">
      <p className="text-sm text-muted">{label}</p>
      <p className="mt-1 font-display text-2xl font-semibold tabular-nums">{formatNumber(day.meanC, 1)} °C</p>
      <p className="text-sm text-muted">
        {formatNumber(day.minC, 1)} bis {formatNumber(day.maxC, 1)} °C · {formatNumber(day.degreeDays, 1)} Gradtage
      </p>
      {day.copFloor === null || day.copRadiator === null ? (
        <p className="mt-3">kaum Heizbedarf</p>
      ) : (
        <dl className="mt-3 grid grid-cols-2 gap-2">
          <div>
            <dt className="text-sm text-muted">Fußbodenheizung</dt>
            <dd className="font-display text-xl font-semibold tabular-nums">{formatNumber(day.copFloor, 1)}</dd>
          </div>
          <div>
            <dt className="text-sm text-muted">Heizkörper</dt>
            <dd className="font-display text-xl font-semibold tabular-nums">{formatNumber(day.copRadiator, 1)}</dd>
          </div>
        </dl>
      )}
    </div>
  );
}
