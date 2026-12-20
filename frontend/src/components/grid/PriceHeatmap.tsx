import { Suspense, lazy, useState, type CSSProperties, type PointerEvent } from 'react';
import type { GridPrices } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { ChartTable } from '../dashboard/ChartTable';
import { AXIS_HOURS, GUIDE_HOURS, columnCenter, dayName, isWeekend, localNow, nowSlot, rowLabel, sharePercent, shortDate, slotTime, startsWeek, sunColumns, type PriceDay } from './priceGrid';
import { PRICE_NONE_CLASS, formatCents, levelColor, levelLabels, priceLevel } from './priceScale';
import { barDomain, dayBar, formatHours, hourName, type BarDomain } from './priceSummary';

const TypicalDayChart = lazy(() => import('./TypicalDayChart').then((module) => ({ default: module.TypicalDayChart })));

const COLUMNS = 96;

function Figure({ label, value, detail }: { label: string; value: string; detail?: string | undefined }) {
  return (
    <div className="rounded-tile bg-track px-4 py-3">
      <dt className="text-sm font-semibold text-muted">{label}</dt>
      <dd className="mt-1">
        <span className="block font-display text-2xl font-semibold tabular-nums">{value}</span>
        {detail === undefined ? null : <span className="mt-0.5 block text-sm text-muted tabular-nums">{detail}</span>}
      </dd>
    </div>
  );
}

/** Vier Kennzahlen über der Heatmap; gerechnet wird in der API (summary) */
function Figures({ data }: { data: GridPrices }) {
  const { average, cheapestHour, dearestHour, negativeHours } = data.summary;
  const days = data.days.filter((day) => day.kind !== 'tomorrow').length;

  return (
    <dl className="mb-6 grid grid-cols-[minmax(0,1fr)] gap-3 min-[520px]:grid-cols-2 min-[1000px]:grid-cols-4">
      <Figure label={`Ø Preis der ${days} Tage`} value={average === null ? '–' : formatCents(average)} />
      <Figure
        label="Günstigste Stunde"
        value={cheapestHour === null ? '–' : formatCents(cheapestHour.price)}
        detail={cheapestHour === null ? undefined : hourName(cheapestHour, data.days)}
      />
      <Figure
        label="Teuerste Stunde"
        value={dearestHour === null ? '–' : formatCents(dearestHour.price)}
        detail={dearestHour === null ? undefined : hourName(dearestHour, data.days)}
      />
      <Figure label="Stunden mit negativem Preis" value={formatHours(negativeHours)} detail={`in ${days} Tagen`} />
    </dl>
  );
}

/** Rechts neben der Zeile: Balken für das Tagesmittel, Strich von Min bis Max, daneben das Mittel als Zahl */
function DayBar({ day, domain }: { day: PriceDay; domain: BarDomain }) {
  const bar = dayBar(day, domain);

  return (
    <div className="price-daybar" aria-hidden="true">
      {bar === null || day.average === null ? null : (
        <>
          <span className="price-daybar-track">
            <span className="price-daybar-mean" style={{ left: `${bar.barFrom}%`, width: `${bar.barTo - bar.barFrom}%` }} />
            <span className="price-daybar-range" data-clipped={bar.clipped ? '' : undefined} style={{ left: `${bar.whiskerFrom}%`, width: `${bar.whiskerTo - bar.whiskerFrom}%` }} />
          </span>
          <span className="price-daybar-value">{formatCents(day.average).replace(' ct/kWh', '')}</span>
        </>
      )}
    </div>
  );
}

function Legend({ steps, sunThreshold }: { steps: number[]; sunThreshold: number | null }) {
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
      {sunThreshold === null ? null : (
        <li className="flex items-center gap-1.5">
          <span aria-hidden="true" className="price-sun inline-block h-3 w-3 shrink-0 rounded-sm border border-line" />
          Sonnenstrom in Schwabmünchen über {sharePercent(sunThreshold)} des Tagesmaximums (Schätzung)
        </li>
      )}
    </ul>
  );
}

function Row({
  day,
  dayIndex,
  steps,
  weekGap,
  now,
  domain,
  sun,
}: {
  day: PriceDay;
  dayIndex: number;
  steps: number[];
  weekGap: boolean;
  now: number | null;
  domain: BarDomain;
  sun: ReadonlySet<number>;
}) {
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
              className={`${level === null ? PRICE_NONE_CLASS : ''}${slot === now ? ' price-now' : ''}${sun.has(slot) ? ' price-sun' : ''}`}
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
      <DayBar day={day} domain={domain} />
    </div>
  );
}

function Heatmap({ data }: { data: GridPrices }) {
  const [active, setActive] = useState<{ day: number; slot: number } | null>(null);
  const [showSun, setShowSun] = useState(true);
  const hasSun = data.days.some((day) => day.sunSlots.length > 0);
  const first = data.days[data.days.length - 1];
  const last = data.days[0];
  const now = localNow(new Date());
  const domain = barDomain(data.days, data.steps);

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
      <Figures data={data} />
      <div aria-hidden="true" className="price-head">
        <span>Ø Tag, Min–Max (ct)</span>
      </div>
      <div
        role="img"
        aria-label={`Börsenstrompreise je Viertelstunde vom ${shortDate(first?.date ?? data.from)} bis ${shortDate(last?.date ?? data.to)}, ein Tag je Zeile, neuester oben`}
        className="price-grid"
        style={{ '--price-columns': COLUMNS } as CSSProperties}
        onPointerOver={onPointer}
        onPointerDown={onPointer}
      >
        {data.days.map((day, dayIndex) => (
          <Row key={day.date} day={day} dayIndex={dayIndex} steps={data.steps} weekGap={startsWeek(data.days, dayIndex)} now={nowSlot(day, now)} domain={domain} sun={sunColumns(day, showSun)} />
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
      <Legend steps={data.steps} sunThreshold={hasSun && showSun ? data.sun.threshold : null} />
      {hasSun ? (
        <label className="mt-3 flex min-h-11 w-fit cursor-pointer items-center gap-2 text-sm">
          <input type="checkbox" className="h-4 w-4 accent-[var(--sg-btn)]" checked={showSun} onChange={(event) => setShowSun(event.target.checked)} />
          Sonnenstunden in Schwabmünchen markieren
        </label>
      ) : null}
      <ChartTable
        caption="Börsenstrompreise je Tag"
        head={['Tag', 'Niedrigster Preis', 'Höchster Preis', 'Mittel']}
        rows={data.days
          .filter((day) => day.average !== null && day.min !== null && day.max !== null)
          .map((day) => [dayName(day), formatCents(day.min ?? 0), formatCents(day.max ?? 0), formatCents(day.average ?? 0)])}
      />
      <p className="mt-3 max-w-prose text-sm">
        Jede Zeile ist ein Tag, jedes Feld eine Viertelstunde von Mitternacht bis Mitternacht, der neueste Tag steht oben.
        Sobald die Preise für morgen feststehen (gegen 13 Uhr), kommt „Morgen“ als oberste Zeile dazu. Grün sind negative und
        sehr günstige Preise, Blaugrau der mittlere Bereich, Orange bis Rot die teuren Viertelstunden. Die Stufen sind fest,
        ein einzelner Ausreißer verschiebt die Farben nicht. Um die Mittagszeit drückt viel Sonnenstrom den Preis, an manchen
        Tagen unter null. Ein Punkt im Feld heißt: In dieser Viertelstunde lieferten die Solaranlagen in Schwabmünchen laut Schätzung
        mehr als {sharePercent(data.sun.threshold)} ihrer höchsten Leistung an diesem Tag. Rechts neben jeder Zeile zeigt der Balken den Durchschnittspreis des Tages, der Strich reicht vom
        niedrigsten bis zum höchsten Preis; Spitzen über der Skala sind abgeschnitten und enden in einem Pfeil.
      </p>
      <Suspense fallback={null}>
        <TypicalDayChart typicalDay={data.typicalDay} days={data.days.filter((day) => day.kind !== 'tomorrow').length} />
      </Suspense>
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
      <p className="mt-6 text-xs text-muted">
        Börsenpreis (Day-Ahead) für Deutschland und Luxemburg, ohne Steuern, Umlagen und Netzentgelte. Quelle: Bundesnetzagentur |
        SMARD.de (CC BY 4.0) über Energy-Charts.
      </p>
    </section>
  );
}
