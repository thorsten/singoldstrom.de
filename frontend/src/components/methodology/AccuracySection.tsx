import type { Accuracy, AccuracyDay } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { formatDate, formatEnergy, formatNumber, formatPercent } from '../../lib/format';

/** „+18 %“, „−10 %“, „±0 %“; ohne Vergleichswert „–“ */
export function formatDeviation(deviation: number | null): string {
  if (deviation === null) {
    return '–';
  }
  const percent = Math.round(deviation * 100);
  if (percent === 0) {
    return '±0 %';
  }
  return `${percent > 0 ? '+' : '−'}${formatNumber(Math.abs(percent))} %`;
}

/** Balken von der Mitte aus: nach rechts = Modell zu hoch, nach links = zu niedrig; bei ±100 % ist die Hälfte voll */
function DeviationBar({ deviation }: { deviation: number | null }) {
  if (deviation === null) {
    return null;
  }
  const width = `${Math.min(Math.abs(deviation), 1) * 50}%`;
  return (
    <span aria-hidden="true" className="relative block h-3 w-full min-w-16 rounded-sm bg-track">
      <span className="absolute inset-y-0 left-1/2 w-px bg-muted" />
      <span
        data-direction={deviation >= 0 ? 'over' : 'under'}
        className="absolute inset-y-0 rounded-sm bg-bar"
        style={deviation >= 0 ? { left: '50%', width } : { right: '50%', width }}
      />
    </span>
  );
}

function summaryText(summary: NonNullable<Accuracy['summary']>): string {
  const percent = Math.round(summary.bias * 100);
  const direction = percent === 0 ? 'gleichauf mit dem' : `${formatPercent(Math.abs(summary.bias))} ${summary.bias > 0 ? 'über' : 'unter'} dem`;
  const span = summary.days === 1 ? `Am ${formatDate(summary.from)}` : `Vom ${formatDate(summary.from)} bis ${formatDate(summary.to)} (${formatNumber(summary.days)} Tage)`;
  return (
    `${span} lag das Wettermodell in der Summe ${direction} Satellitenwert ` +
    `(${formatEnergy(summary.modelKwh)} gegen ${formatEnergy(summary.satelliteKwh)}). ` +
    `Die mittlere Abweichung je Tag, gewichtet nach Ertrag, beträgt ${formatPercent(summary.meanAbsoluteDeviation)}. ` +
    `An ${formatNumber(summary.overestimatedDays)} von ${formatNumber(summary.days)} ${summary.days === 1 ? 'Tag' : 'Tagen'} lag das Modell zu hoch.`
  );
}

function DayRow({ day }: { day: AccuracyDay }) {
  return (
    <tr className="border-t border-line">
      <th scope="row" className="py-1.5 pr-3 text-left font-normal tabular-nums">
        {formatDate(day.date)}
      </th>
      <td className="py-1.5 pr-3 text-right tabular-nums">{formatEnergy(day.modelKwh)}</td>
      <td className="py-1.5 pr-3 text-right tabular-nums">{formatEnergy(day.satelliteKwh)}</td>
      <td className="py-1.5 pr-3 text-right font-semibold tabular-nums">{formatDeviation(day.deviation)}</td>
      <td className="hidden w-1/4 py-1.5 sm:table-cell">
        <DeviationBar deviation={day.deviation} />
      </td>
    </tr>
  );
}

/** Prognosegüte auf /methodik: Wettermodell gegen Satellitenkorrektur, als Zusammenfassung und je Tag */
export function AccuracySection() {
  const accuracy = useApi<Accuracy>('/api/accuracy');

  return (
    <>
      <h2 id="guete">Wie gut trifft das Wettermodell?</h2>
      <p>
        Für jeden Tag vergleichen wir, was das Wettermodell allein ergeben hätte, mit dem Wert nach der Korrektur durch
        Satellitendaten. „Wettermodell“ ist dabei der letzte Wert, den das Dashboard vor der Korrektur gezeigt hat, also die
        Prognose desselben Tages. Maßstab ist der Satellit, keine Messung an den Anlagen: Beide Werte nutzen dieselben
        Anlagendaten und dieselbe Performance Ratio. Der Vergleich zeigt deshalb nur, wie gut die Einstrahlung getroffen war,
        nicht, wie nah die Schätzung an der tatsächlichen Erzeugung liegt. Die letzten zwei Tage fehlen, weil ihre Korrektur noch
        läuft.
      </p>
      {accuracy.status === 'ok' && accuracy.data.summary ? <p data-testid="accuracy-summary">{summaryText(accuracy.data.summary)}</p> : null}
      {accuracy.status === 'ok' && accuracy.data.days.length === 0 ? (
        <p data-testid="accuracy-empty">
          Noch gibt es keinen vergleichbaren Tag. Die Modellwerte bewahren wir erst seit Ende Dezember 2026 auf; die Auswertung
          füllt sich mit jedem korrigierten Tag und reicht höchstens {formatNumber(accuracy.data.windowDays)} Tage zurück.
        </p>
      ) : null}
      {accuracy.status === 'ok' && accuracy.data.days.length > 0 ? (
        <div className="overflow-x-auto">
          <table className="w-full border-collapse text-sm">
            <caption className="pb-2 text-left text-muted">
              Erzeugung je Tag laut Wettermodell und nach der Satellitenkorrektur, neuester Tag zuerst. Abweichung: Modell gegenüber
              Satellit.
            </caption>
            <thead>
              <tr>
                <th scope="col" className="pb-1 pr-3 text-left font-semibold text-muted">
                  Tag
                </th>
                <th scope="col" className="pb-1 pr-3 text-right font-semibold text-muted">
                  Wettermodell
                </th>
                <th scope="col" className="pb-1 pr-3 text-right font-semibold text-muted">
                  Satellit
                </th>
                <th scope="col" className="pb-1 pr-3 text-right font-semibold text-muted">
                  Abweichung
                </th>
                <td className="hidden sm:table-cell" />
              </tr>
            </thead>
            <tbody>
              {[...accuracy.data.days].reverse().map((day) => (
                <DayRow key={day.date} day={day} />
              ))}
            </tbody>
          </table>
        </div>
      ) : null}
      {accuracy.status === 'error' ? <p role="status">Die Prognosegüte konnte nicht geladen werden.</p> : null}
    </>
  );
}
