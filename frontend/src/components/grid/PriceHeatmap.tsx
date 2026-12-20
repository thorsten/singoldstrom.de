import { useState, type PointerEvent } from 'react';
import type { GridPrices } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { ChartTable } from '../dashboard/ChartTable';
import { PRICE_NONE_CLASS, formatCents, levelColor, levelLabels, priceLevel } from './priceScale';

// Eigene Tabelle statt Intl: Die Kurzform mit oder ohne Punkt hängt von der ICU-Version des Browsers ab
const WEEKDAYS = ['So.', 'Mo.', 'Di.', 'Mi.', 'Do.', 'Fr.', 'Sa.'];
const HOURS = [0, 6, 12, 18, 24];

/** „17.12.“ aus „2026-12-17“ */
function shortDate(date: string): string {
  return `${date.slice(8, 10)}.${date.slice(5, 7)}.`;
}

function weekday(date: string): string {
  return WEEKDAYS[new Date(`${date}T00:00:00Z`).getUTCDay()] ?? '';
}

function slotTime(slot: number): string {
  return `${String(Math.floor(slot / 4)).padStart(2, '0')}:${String((slot % 4) * 15).padStart(2, '0')}`;
}

function prices(values: (number | null)[]): number[] {
  return values.filter((value): value is number => value !== null);
}

function Legend({ steps }: { steps: number[] }) {
  return (
    <ul aria-label="Legende" className="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
      {levelLabels(steps).map((label, level) => (
        <li key={label} className="flex items-center gap-1.5">
          <span aria-hidden="true" className="inline-block h-3 w-3 shrink-0 rounded-sm" style={{ background: levelColor(level) }} />
          {label}
        </li>
      ))}
      <li className="flex items-center gap-1.5">
        <span aria-hidden="true" className={`inline-block h-3 w-3 shrink-0 rounded-sm border border-line ${PRICE_NONE_CLASS}`} />
        kein Wert
      </li>
    </ul>
  );
}

function Heatmap({ data }: { data: GridPrices }) {
  const [active, setActive] = useState<{ day: number; slot: number } | null>(null);
  const first = data.days[data.days.length - 1];
  const last = data.days[0];

  const onPointer = (event: PointerEvent<HTMLDivElement>): void => {
    const target = event.target as HTMLElement;
    const { day, slot } = target.dataset;
    if (day !== undefined && slot !== undefined) {
      setActive({ day: Number(day), slot: Number(slot) });
    }
  };
  const activeDay = active ? data.days[active.day] : undefined;
  const activePrice = active && activeDay ? (activeDay.slots[active.slot] ?? null) : null;

  return (
    <>
      <div
        role="img"
        aria-label={`Börsenstrompreise je Viertelstunde vom ${shortDate(first?.date ?? data.from)} bis ${shortDate(last?.date ?? data.to)}, ein Tag je Zeile, neuester oben`}
        className="grid gap-y-px"
        style={{ gridTemplateColumns: '2.75rem repeat(96, minmax(0, 1fr))' }}
        onPointerOver={onPointer}
        onPointerDown={onPointer}
      >
        {data.days.map((day, dayIndex) => (
          <div key={day.date} className="contents">
            <span className="pr-1 text-right text-[10px] leading-3 text-muted tabular-nums">{shortDate(day.date)}</span>
            {day.slots.map((price, slot) => {
              const level = priceLevel(price, data.steps);
              return level === null ? (
                <span key={slot} data-day={dayIndex} data-slot={slot} className={`h-3 ${PRICE_NONE_CLASS}`} />
              ) : (
                <span key={slot} data-day={dayIndex} data-slot={slot} data-level={level} className="h-3" style={{ background: levelColor(level) }} />
              );
            })}
          </div>
        ))}
      </div>
      <div aria-hidden="true" className="ml-11 mt-1 flex justify-between text-[10px] text-muted tabular-nums">
        {HOURS.map((hour) => (
          <span key={hour}>{hour} Uhr</span>
        ))}
      </div>
      <p className="mt-3 min-h-5 text-sm font-semibold tabular-nums" aria-live="polite">
        {active && activeDay
          ? `${weekday(activeDay.date)}, ${shortDate(activeDay.date)}, ${slotTime(active.slot)} Uhr: ${activePrice === null ? 'kein Wert' : formatCents(activePrice)}`
          : 'Mit dem Zeiger oder Finger auf ein Feld: Tag, Uhrzeit und Preis.'}
      </p>
      <Legend steps={data.steps} />
      <ChartTable
        caption="Börsenstrompreise je Tag"
        head={['Tag', 'Niedrigster Preis', 'Höchster Preis', 'Mittel']}
        rows={data.days
          .filter((day) => day.average !== null)
          .map((day) => {
            const values = prices(day.slots);
            return [`${weekday(day.date)}, ${shortDate(day.date)}`, formatCents(Math.min(...values)), formatCents(Math.max(...values)), formatCents(day.average ?? 0)];
          })}
      />
    </>
  );
}

export function PriceHeatmap() {
  const history = useApi<GridPrices>('/api/grid/prices');
  const hasPrices = history.status === 'ok' && history.data.days.some((day) => day.average !== null);

  return (
    <section aria-labelledby="price-heatmap-heading" className="card">
      <h2 id="price-heatmap-heading" className="text-h2 font-semibold">
        Börsenstrompreise der letzten 30 Tage
      </h2>
      <div className="mt-4">
        {history.status === 'ok' ? (
          hasPrices ? (
            <Heatmap data={history.data} />
          ) : (
            <p>Noch keine Preise.</p>
          )
        ) : history.status === 'error' ? (
          <p role="alert">Die Börsenstrompreise sind gerade nicht verfügbar.</p>
        ) : (
          <p role="status" className="text-muted">
            Börsenstrompreise werden geladen …
          </p>
        )}
      </div>
      <p className="mt-3 max-w-prose text-sm">
        Jede Zeile ist ein Tag, jedes Feld eine Viertelstunde von Mitternacht bis Mitternacht. Grün sind negative und sehr
        günstige Preise, Blaugrau der mittlere Bereich, Orange bis Rot die teuren Viertelstunden. Die Stufen sind fest, ein
        einzelner Ausreißer verschiebt die Farben nicht. Um die Mittagszeit drückt viel Sonnenstrom den Preis, an manchen Tagen unter null.
      </p>
      <p className="mt-2 text-xs text-muted">
        Börsenpreis (Day-Ahead) für Deutschland und Luxemburg, ohne Steuern, Umlagen und Netzentgelte. Quelle: Bundesnetzagentur |
        SMARD.de (CC BY 4.0) über Energy-Charts.
      </p>
    </section>
  );
}
