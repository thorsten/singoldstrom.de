import type { GridFrequency, GridMix } from '../../../api/types';
import { useApi } from '../../../hooks/useApi';
import { formatPercent } from '../../../lib/format';
import { FrequencyReading } from '../../grid/FrequencyCard';
import { PowerMixChart } from '../../grid/PowerMixCard';
import { Slide } from './Slide';

export const GRID_TITLE = 'Stromnetz';

const FREQUENCY_POLL_MS = 30_000;

/** Eigene Komponente, damit die Frequenz nur abgefragt wird, solange diese Ansicht zu sehen ist */
function Frequency() {
  const frequency = useApi<GridFrequency>('/api/grid/frequency', FREQUENCY_POLL_MS);
  if (frequency.status !== 'ok') {
    return null;
  }
  return (
    <div>
      <h2 className="kiosk-text font-semibold">Netzfrequenz</h2>
      <div className="kiosk-zoom mx-auto max-w-md">
        <FrequencyReading data={frequency.data} />
      </div>
    </div>
  );
}

export function GridSlide({ mix }: { mix: GridMix }) {
  return (
    <Slide title={GRID_TITLE}>
      <div className="grid grid-cols-1 items-center gap-[5vmin] lg:grid-cols-2">
        <Frequency />
        <div>
          <h2 className="kiosk-text font-semibold">Strommix Deutschland</h2>
          <div className="kiosk-zoom mt-[1vmin]">
            <PowerMixChart data={mix} />
          </div>
          {mix.renewableShare === null ? null : (
            <p className="kiosk-text mt-[2vmin]">
              <strong>{formatPercent(mix.renewableShare)}</strong> der Erzeugung sind erneuerbar.
            </p>
          )}
        </div>
      </div>
    </Slide>
  );
}
