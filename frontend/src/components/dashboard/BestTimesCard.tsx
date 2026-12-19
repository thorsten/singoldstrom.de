import type { BestTimeDay, BestTimeHour, BestTimes } from '../../api/types';
import { clockTime, formatNumber } from '../../lib/format';

const HOUR_MS = 60 * 60 * 1000;
const LEVELS = 5;
const LEVEL_CLASS = ['score-none', 'bg-score-1', 'bg-score-2', 'bg-score-3', 'bg-score-4', 'bg-score-5'];
const USES = 'E-Auto laden, Waschmaschine, Spülmaschine';

/** Stufe 1–5 aus dem Gesamtwert (0–1), 0 = keine Daten */
export function scoreLevel(score: number | null): number {
  if (score === null) {
    return 0;
  }
  return Math.min(LEVELS, Math.max(1, Math.ceil(score * LEVELS)));
}

/** „11:00“–„14:00“ → „11–14 Uhr“ */
export function windowLabel(window: { from: string; to: string }): string {
  return `${Number(window.from.slice(0, 2))}–${Number(window.to.slice(0, 2))} Uhr`;
}

const percent = (value: number | null): string => (value === null ? '–' : `${formatNumber(value)} %`);
const centsPerKwh = (eurMwh: number | null): string => (eurMwh === null ? '–' : `${formatNumber(eurMwh / 10, 1)} ct/kWh`);
const kw = (value: number): string => `${formatNumber(value)} kW`;

function tooltip(hour: BestTimeHour): string {
  return `${clockTime(hour.start)} Uhr: Erneuerbare ${percent(hour.renewableShare)}, Börsenpreis ${centsPerKwh(hour.priceEurMwh)} (ohne Steuern und Netzentgelte), Solar Schwabmünchen ${kw(hour.pvKw)}`;
}

/** Vergleich über Zeitpunkte: Am Ende der Sommerzeit gibt es 02:00 zweimal */
function isInWindow(day: BestTimeDay, hour: BestTimeHour): boolean {
  if (day.window === null) {
    return false;
  }
  const start = new Date(hour.start).getTime();
  return start >= new Date(day.window.start).getTime() && start < new Date(day.window.end).getTime();
}

function HourStrip({ day, label, now }: { day: BestTimeDay; label: string; now: Date }) {
  return (
    <div className="mt-4">
      <div role="img" aria-label={label} className="flex h-10 gap-0.5">
        {day.hours.map((hour) => {
          const level = scoreLevel(hour.score);
          const inWindow = isInWindow(day, hour);
          const past = new Date(hour.start).getTime() + HOUR_MS <= now.getTime();
          return (
            <div
              key={hour.start}
              title={tooltip(hour)}
              data-level={level}
              data-window={inWindow ? 'true' : undefined}
              className={`flex-1 rounded-sm ${LEVEL_CLASS[level] ?? 'score-none'} ${past ? 'opacity-40' : ''}`}
            />
          );
        })}
      </div>
      {/* Fenster als Balken in Textfarbe unter dem Band: auf der Fläche kontrastreicher als ein Rahmen um die Zellen */}
      <div aria-hidden="true" className="mt-1 flex h-1 gap-0.5">
        {day.hours.map((hour) => (
          <div key={hour.start} className={`flex-1 rounded-full ${isInWindow(day, hour) ? 'bg-text' : ''}`} />
        ))}
      </div>
      <div aria-hidden="true" className="mt-1 flex justify-between text-xs tabular-nums text-muted">
        <span>0</span>
        <span>6</span>
        <span>12</span>
        <span>18</span>
        <span>24</span>
      </div>
    </div>
  );
}

function HourTable({ day, caption }: { day: BestTimeDay; caption: string }) {
  return (
    <div className="mt-2 overflow-x-auto">
      <table className="w-full border-collapse text-sm">
        <caption className="sr-only">{caption}</caption>
        <thead>
          <tr className="text-left text-muted">
            <th scope="col" className="py-1 pr-2 font-semibold">Uhrzeit</th>
            <th scope="col" className="py-1 pr-2 text-right font-semibold">Erneuerbare</th>
            <th scope="col" className="py-1 pr-2 text-right font-semibold">Börsenpreis</th>
            <th scope="col" className="py-1 text-right font-semibold">Solar Schwabmünchen</th>
          </tr>
        </thead>
        <tbody>
          {day.hours.map((hour) => (
            <tr key={hour.start} className="border-t border-line">
              <th scope="row" className="py-1 pr-2 text-left font-normal tabular-nums">{clockTime(hour.start)}</th>
              <td className="py-1 pr-2 text-right tabular-nums">{percent(hour.renewableShare)}</td>
              <td className="py-1 pr-2 text-right tabular-nums">{centsPerKwh(hour.priceEurMwh)}</td>
              <td className="py-1 text-right tabular-nums">{kw(hour.pvKw)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function DayColumn({ title, day, now, isToday }: { title: string; day: BestTimeDay; now: Date; isToday: boolean }) {
  const lower = title.toLowerCase();
  const headline = day.pending
    ? 'Empfehlung ab etwa 13 Uhr'
    : day.window
      ? windowLabel(day.window)
      : isToday
        ? 'Für heute keine Empfehlung mehr'
        : 'Keine Empfehlung möglich';
  const stripLabel = day.window ? `Beste Zeit ${lower} ${windowLabel(day.window).replace('–', ' bis ')}` : `Stundenwerte ${lower}`;

  // Drei Zeilen im Subgrid der Karte (Titel, Text, Band): So stehen die Bänder beider Tage auf gleicher Höhe,
  // auch wenn bei einem Tag ein Hinweis mehr steht oder die Überschrift umbricht.
  return (
    <div data-testid="best-times-day" className="row-span-3 grid grid-rows-subgrid gap-y-0">
      <h3 className="text-sm font-semibold text-muted">{title}</h3>
      <div>
        <p className="mt-1 font-display text-3xl font-semibold tabular-nums">{headline}</p>
        {day.window ? <p className="mt-1 text-sm text-muted">{USES}</p> : null}
        {day.window && day.withoutGridForecast ? (
          <p className="mt-1 text-sm text-muted">Ohne Netzprognose: nur Börsenpreis und Solarprognose</p>
        ) : null}
      </div>
      <div>
        {day.hours.length > 0 ? (
          <>
            <HourStrip day={day} label={stripLabel} now={now} />
            <details className="mt-3 text-sm">
              <summary className="inline-flex min-h-11 cursor-pointer items-center">Stundenwerte anzeigen</summary>
              <HourTable day={day} caption={`Stundenwerte ${lower}`} />
            </details>
          </>
        ) : null}
      </div>
    </div>
  );
}

/**
 * „Beste Zeit für Strom“: empfohlenes Zeitfenster für heute und morgen als Text, darunter das Stundenband.
 * Die aufklappbare Tabelle ist die Text-Alternative zum Band (statt einer zusätzlichen versteckten ChartTable).
 */
export function BestTimesCard({ bestTimes, now = new Date() }: { bestTimes: BestTimes; now?: Date }) {
  const [today, tomorrow] = bestTimes.days;

  return (
    <section aria-labelledby="best-times-heading" className="card">
      <h2 id="best-times-heading" className="text-h2 font-semibold">
        Beste Zeit für Strom
      </h2>
      <p className="mt-1 text-sm text-muted">
        Wann das Stromnetz besonders grün und der Börsenstrom günstig ist, ergänzt um die Solarprognose für Schwabmünchen.
      </p>
      <div className="mt-6 grid grid-cols-[minmax(0,1fr)] gap-8 min-[900px]:grid-cols-2">
        {today ? <DayColumn title="Heute" day={today} now={now} isToday /> : null}
        {tomorrow ? <DayColumn title="Morgen" day={tomorrow} now={now} isToday={false} /> : null}
      </div>
    </section>
  );
}
