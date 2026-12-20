import type { BestTimeDay, BestTimes } from '../../../api/types';
import { currentLight, LIGHT_CLASS, LIGHT_STATUS, windowLabel } from '../../dashboard/BestTimesCard';
import { Slide } from './Slide';

export const BEST_TIME_TITLE = 'Beste Zeit für Strom';

const usable = (day: BestTimeDay | undefined): day is BestTimeDay => day !== undefined && !day.pending;

/** Die Ansicht hat etwas zu zeigen, wenn heute ein Zeitfenster oder ein Ampelwert für jetzt vorliegt */
export function hasBestTime(bestTimes: BestTimes, now: Date): boolean {
  const today = bestTimes.days[0];
  return usable(today) && (today.window !== null || currentLight(today.trafficLight, now) !== null);
}

export function BestTimeSlide({ bestTimes }: { bestTimes: BestTimes }) {
  const [today, tomorrow] = bestTimes.days;
  const light = usable(today) ? currentLight(today.trafficLight, new Date()) : null;

  return (
    <Slide title={BEST_TIME_TITLE}>
      {usable(today) && today.window !== null ? (
        <>
          <p className="kiosk-text text-muted">Heute am besten</p>
          <p data-testid="kiosk-window" className="kiosk-display font-display font-semibold tabular-nums">
            {windowLabel(today.window)}
          </p>
          <p className="kiosk-text mt-[1vmin] text-muted">für E-Auto, Waschmaschine und Spülmaschine</p>
        </>
      ) : null}
      {light === null ? null : (
        <p className="kiosk-text mt-[4vmin] flex items-center gap-[0.6em]">
          <span aria-hidden="true" className={`inline-block h-[1em] w-[1em] shrink-0 rounded-full ${LIGHT_CLASS[light]}`} />
          <span>Stromampel jetzt: {LIGHT_STATUS[light]}</span>
        </p>
      )}
      {usable(tomorrow) && tomorrow.window !== null ? (
        <p className="kiosk-text mt-[2vmin]">
          Morgen am besten: <strong>{windowLabel(tomorrow.window)}</strong>
        </p>
      ) : null}
    </Slide>
  );
}
