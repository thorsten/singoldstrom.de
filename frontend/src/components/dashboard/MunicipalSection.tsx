import type { Municipal } from '../../api/types';
import { formatEnergy, formatNumber, formatPeak } from '../../lib/format';

/**
 * Sachliche Liste der Solaranlagen, die die Stadt oder ihre Eigenbetriebe betreiben. Ohne Wertung, ohne Karte.
 */
export function MunicipalSection({ data }: { data: Municipal }) {
  if (data.units.length === 0) {
    return null;
  }

  return (
    <section aria-labelledby="municipal-heading" className="card">
      <h2 id="municipal-heading" className="text-h2 font-semibold">
        Was macht die Stadt selbst?
      </h2>
      <p className="mt-2 max-w-3xl text-muted">
        Solaranlagen, die die Stadt Schwabmünchen oder ihre Eigenbetriebe laut Marktstammdatenregister betreiben. Der Jahresertrag ist
        geschätzt: Leistung × {formatNumber(data.specificYieldKwhPerKwp)} kWh je kWp.
      </p>
      <div className="mt-4 overflow-x-auto">
        <table className="w-full text-left tabular-nums">
          <thead className="text-sm text-muted">
            <tr>
              <th scope="col" className="py-2 pr-4 font-medium">
                Anlage
              </th>
              <th scope="col" className="py-2 pr-4 text-right font-medium">
                Leistung
              </th>
              <th scope="col" className="py-2 pr-4 text-right font-medium">
                Baujahr
              </th>
              <th scope="col" className="py-2 text-right font-medium">
                Ertrag pro Jahr
              </th>
            </tr>
          </thead>
          <tbody>
            {data.units.map((unit, index) => (
              <tr key={`${unit.name ?? 'unit'}-${index}`} className="border-t border-line">
                <td className="py-2 pr-4">{unit.name ?? `Anlage ${index + 1}`}</td>
                <td className="py-2 pr-4 text-right">{formatPeak(unit.kwp)}</td>
                <td className="py-2 pr-4 text-right">{unit.commissionedYear ?? '–'}</td>
                <td className="py-2 text-right">{formatEnergy(unit.estimatedAnnualKwh)}</td>
              </tr>
            ))}
          </tbody>
          <tfoot className="font-semibold">
            <tr className="border-t border-line">
              <th scope="row" className="py-2 pr-4 text-left">
                Summe
              </th>
              <td className="py-2 pr-4 text-right">{formatPeak(data.totals.kwp)}</td>
              <td className="py-2 pr-4" />
              <td className="py-2 text-right">{formatEnergy(data.totals.estimatedAnnualKwh)}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </section>
  );
}
