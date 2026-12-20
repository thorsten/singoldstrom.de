import type { Hydro } from '../../api/types';
import { formatNumber, formatPercent, formatPower } from '../../lib/format';

/**
 * Wasserkraft der Stadt als installierte Leistung und erwarteter Jahresertrag. Einen aktuellen Wert gibt es nicht:
 * Abflussdaten dürfen nicht automatisch abgerufen werden. Ohne Anlagen erscheint nichts.
 */
export function HydroCard({ data }: { data: Hydro }) {
  if (data.units === 0) {
    return null;
  }

  return (
    <section aria-labelledby="hydro-heading" className="card">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="hydro-heading" className="text-h2 font-semibold">
          Wasserkraft
        </h2>
        <a className="text-sm text-muted underline" href="/methodik#wasserkraft">
          So rechnen wir
        </a>
      </div>
      <p className="mt-2 font-display text-3xl font-semibold tabular-nums">{formatPower(data.capacityKw)}</p>
      <p className="mt-1">
        installierte Leistung in {formatNumber(data.units)} {data.units === 1 ? 'Anlage' : 'Anlagen'}. Im Jahr erzeugen sie rund{' '}
        <strong>{formatNumber(data.annualMwh)} MWh</strong>
        {data.consumptionShare === null ? null : <>, das sind etwa {formatPercent(data.consumptionShare)} des Stromverbrauchs der Stadt</>}.
      </p>
      <p className="mt-1 text-sm text-muted">
        Jahreswert, gerechnet mit {formatNumber(data.assumptions.fullLoadHours)} Volllaststunden. Wie viel die Wasserkraft gerade liefert,
        wissen wir nicht.
      </p>
      {data.co2Tonnes === null ? null : (
        <p className="mt-1 text-sm text-muted" data-testid="hydro-co2">
          Das vermeidet rund {formatNumber(data.co2Tonnes)} t CO₂ im Jahr (geschätzt).
        </p>
      )}
    </section>
  );
}
