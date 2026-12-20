import { useState, type CSSProperties, type PointerEvent } from 'react';
import type { GridPrices } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { ChartTable } from '../dashboard/ChartTable';
import { AXIS_HOURS, GUIDE_HOURS, columnCenter, dayName, isWeekend, localNow, nowSlot, rowLabel, shortDate, slotTime, startsWeek, type PriceDay } from './priceGrid';
import { PRICE_NONE_CLASS, formatCents, levelColor, levelLabels, priceLevel } from './priceScale';

const COLUMNS = 96;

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
      <li className="flex items-center gap-1.5">
        <span aria-hidden="true" className="price-now mx-1 inline-block h-3 w-2 shrink-0" />
        jetzt
      </li>
    </ul>
  );
}

function Row({ day, dayIndex, steps, weekGap, now }: { day: PriceDay; dayIndex: number; steps: number[]; weekGap: boolean; now: number | null }) {
  return (
    <div className="price-row" data-kind={day.kind} data-week-gap={weekGap ? '' : undefined} data-now={now === null ? undefined : ''}>
      <span className="price-label" data-weekend={isWeekend(day.weekday) ? '' : undefined}>
        {rowLabel(day)}
      </span>
      <div className="price-cells">
        {day.slots.map((price, slot) => {
          const level = priceLevel(price, steps);
          return (
            <span
              key={slot}
              data-day={dayIndex}
              data-slot={slot}
              data-level={level ?? undefined}
              className={`${level === null ? PRICE_NONE_CLASS : ''}${slot === now ? ' price-now' : ''}`}
              style={level === null ? undefined : { background: levelColor(level) }}
            />
          );
        })}
        {now === null ? null : (
          <span className="price-now-label" style={{ left: `${columnCenter(now, COLUMNS)}%` }}>
            jetzt
          </span>
        )}
      </div>
    </div>
  );
}

function Heatmap({ data }: { data: GridPrices }) {
  const [active, setActive] = useState<{ day: number; slot: number } | null>(null);
  const first = data.days[data.days.length - 1];
  const last = data.days[0];
  const now = localNow(new Date());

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
        className="price-grid"
        style={{ '--price-columns': COLUMNS } as CSSProperties}
        onPointerOver={onPointer}
        onPointerDown={onPointer}
      >
        {data.days.map((day, dayIndex) => (
          <Row key={day.date} day={day} dayIndex={dayIndex} steps={data.steps} weekGap={startsWeek(data.days, dayIndex)} now={nowSlot(day, now)} />
        ))}
        <div aria-hidden="true" className="price-guides">
          {GUIDE_HOURS.map((hour) => (
            <span key={hour} style={{ left: `${(hour / 24) * 100}%` }} />
          ))}
        </div>
      </div>
      <div aria-hidden="true" className="price-axis">
        {AXIS_HOURS.map((hour) => (
          <span key={hour} style={{ left: `${(hour / 24) * 100}%` }}>
            {hour} Uhr
          </span>
        ))}
      </div>
      <p className="mt-3 min-h-5 text-sm font-semibold tabular-nums" aria-live="polite">
        {active && activeDay
          ? `${dayName(activeDay)}, ${slotTime(active.slot)} Uhr: ${activePrice === null ? 'kein Wert' : formatCents(activePrice)}`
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
            return [dayName(day), formatCents(Math.min(...values)), formatCents(Math.max(...values)), formatCents(day.average ?? 0)];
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
        Jede Zeile ist ein Tag, jedes Feld eine Viertelstunde von Mitternacht bis Mitternacht, der neueste Tag steht oben.
        Sobald die Preise für morgen feststehen (gegen 13 Uhr), kommt „Morgen“ als oberste Zeile dazu. Grün sind negative und
        sehr günstige Preise, Blaugrau der mittlere Bereich, Orange bis Rot die teuren Viertelstunden. Die Stufen sind fest,
        ein einzelner Ausreißer verschiebt die Farben nicht. Um die Mittagszeit drückt viel Sonnenstrom den Preis, an manchen
        Tagen unter null.
      </p>
      <p className="mt-2 text-xs text-muted">
        Börsenpreis (Day-Ahead) für Deutschland und Luxemburg, ohne Steuern, Umlagen und Netzentgelte. Quelle: Bundesnetzagentur |
        SMARD.de (CC BY 4.0) über Energy-Charts.
      </p>
    </section>
  );
}
