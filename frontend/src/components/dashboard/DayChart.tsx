import { Area, CartesianGrid, ComposedChart, Line, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { useState } from 'react';
import type { Generation, GridForecast } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatEnergy, formatNumber, formatPercent, formatPower } from '../../lib/format';
import { ChartTable } from './ChartTable';
import { buildDayRows, nowSlot, type DayRow } from './dayChartData';

const HOUR_TICKS = ['06:00', '09:00', '12:00', '15:00', '18:00'];

interface TooltipEntry {
  dataKey?: unknown;
  value?: unknown;
}

function ChartTooltip({ active, payload, label }: { active?: boolean; payload?: readonly TooltipEntry[]; label?: unknown }) {
  if (!active || !payload || payload.length === 0) {
    return null;
  }
  const value = (key: keyof DayRow): number | null => {
    const entry = payload.find((item) => item.dataKey === key);
    return typeof entry?.value === 'number' ? entry.value : null;
  };
  const today = value('today') ?? value('forecast');
  const yesterday = value('yesterday');
  const germanySolar = value('germanySolar');
  const germanyLoad = value('germanyLoad');

  return (
    <div className="rounded-tile border border-hero-line bg-hero px-3 py-2 text-sm text-white shadow-lg">
      <p className="font-semibold tabular-nums">{String(label)} Uhr</p>
      {today !== null ? (
        <p className="tabular-nums">
          {value('today') !== null ? 'Heute' : 'Prognose'}: {formatPower(today)}
        </p>
      ) : null}
      {yesterday !== null ? <p className="tabular-nums text-hero-muted">Gestern: {formatPower(yesterday)}</p> : null}
      {germanySolar !== null ? (
        <p className="tabular-nums text-hero-muted">Solar Deutschland: {formatPercent(germanySolar)} der Tagesspitze</p>
      ) : null}
      {germanyLoad !== null ? (
        <p className="tabular-nums text-hero-muted">Last Deutschland: {formatPercent(germanyLoad)} der Tagesspitze</p>
      ) : null}
    </div>
  );
}

/**
 * Tageskurve der Stadt in kW. Mit forecast liegen dahinter zwei dünne Linien für Deutschland (Solar- und Lastprognose),
 * jede bezogen auf ihre eigene Tagesspitze, auf einer eigenen Achse von 0 bis 100 %. Sie zeigen den Verlauf, nicht die
 * Höhe; die Linien lassen sich über die Legende abschalten (gilt bis zum Neuladen).
 */
export function DayChart({ generation, forecast = null }: { generation: Generation; forecast?: GridForecast | null }) {
  const colors = useThemeColors();
  const [solarOn, setSolarOn] = useState(true);
  const [loadOn, setLoadOn] = useState(true);
  const rows = buildDayRows(generation, forecast);
  const now = nowSlot(generation);
  const { totals } = generation;
  const hasSolar = rows.some((row) => row.germanySolar !== null);
  const hasLoad = rows.some((row) => row.germanyLoad !== null);
  const showSolar = hasSolar && solarOn;
  const showLoad = hasLoad && loadOn;
  const germany =
    showSolar && showLoad
      ? ' Dazu die Prognose für Solarstrom und Last in Deutschland, jeweils im Verhältnis zur Tagesspitze.'
      : showSolar
        ? ' Dazu die Prognose für Solarstrom in Deutschland, im Verhältnis zur Tagesspitze.'
        : showLoad
          ? ' Dazu die Prognose für die Last in Deutschland, im Verhältnis zur Tagesspitze.'
          : '';
  const label =
    `Geschätzte PV-Erzeugung heute im Tagesverlauf: Spitze ${formatPower(totals.peakKw)}, ` +
    `Ertrag heute ${formatEnergy(totals.kwh)} inklusive Prognose, gestern ${formatEnergy(totals.previousKwh)}.${germany}`;
  const share = (value: number | null): string => (value === null ? '–' : formatPercent(value));

  return (
    <figure className="rounded-card bg-hero-chart p-5 text-white sm:p-6">
      <figcaption className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
        <span className="font-display text-lg font-semibold">Tagesverlauf</span>
        <span className="flex flex-wrap gap-4 text-sm text-hero-muted" aria-hidden="true">
          <LegendItem color={colors.sun} label="Heute" />
          <LegendItem color={colors.sun} label="Prognose" dashed />
          <LegendItem color={colors.heroMuted} label="Gestern" />
        </span>
        {hasSolar || hasLoad ? (
          <span className="flex flex-wrap gap-2 text-sm text-hero-muted">
            {hasSolar ? (
              <LegendToggle color={colors.heroGermanySolar} label="Solar Deutschland" dash={GERMANY_SOLAR_DASH} pressed={solarOn} onToggle={() => setSolarOn((on) => !on)} />
            ) : null}
            {hasLoad ? (
              <LegendToggle color={colors.heroGermanyLoad} label="Last Deutschland" dash={GERMANY_LOAD_DASH} pressed={loadOn} onToggle={() => setLoadOn((on) => !on)} />
            ) : null}
          </span>
        ) : null}
      </figcaption>
      <div role="img" aria-label={label} className="h-60 w-full sm:h-72">
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 260 }}>
          <ComposedChart data={rows} margin={{ top: 22, right: showSolar || showLoad ? 0 : 12, bottom: 0, left: -12 }}>
            <defs>
              <linearGradient id="sun-fill" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stopColor={colors.sun} stopOpacity={0.55} />
                <stop offset="100%" stopColor={colors.sun} stopOpacity={0.02} />
              </linearGradient>
            </defs>
            <CartesianGrid vertical={false} stroke={colors.heroLine} strokeDasharray="2 4" />
            <XAxis
              dataKey="slot"
              ticks={HOUR_TICKS}
              tick={{ fill: colors.heroMuted, fontSize: 12 }}
              axisLine={false}
              tickLine={false}
            />
            <YAxis
              yAxisId="kw"
              tick={{ fill: colors.heroMuted, fontSize: 12 }}
              tickFormatter={(value: number) => formatNumber(value)}
              axisLine={false}
              tickLine={false}
              width={56}
            />
            {showSolar || showLoad ? (
              <YAxis
                yAxisId="share"
                orientation="right"
                domain={[0, 1]}
                ticks={[0, 1]}
                tick={{ fill: colors.heroMuted, fontSize: 12 }}
                tickFormatter={(value: number) => `${formatNumber(value * 100)} %`}
                axisLine={false}
                tickLine={false}
                width={52}
              />
            ) : null}
            <Tooltip content={<ChartTooltip />} cursor={{ stroke: colors.heroMuted, strokeWidth: 1 }} />
            {showLoad ? (
              <Line
                yAxisId="share"
                type="monotone"
                dataKey="germanyLoad"
                stroke={colors.heroGermanyLoad}
                strokeWidth={1.5}
                strokeDasharray={GERMANY_LOAD_DASH}
                strokeLinecap="round"
                dot={false}
                activeDot={false}
                isAnimationActive={false}
                connectNulls
              />
            ) : null}
            {showSolar ? (
              <Line
                yAxisId="share"
                type="monotone"
                dataKey="germanySolar"
                stroke={colors.heroGermanySolar}
                strokeWidth={1.5}
                strokeDasharray={GERMANY_SOLAR_DASH}
                dot={false}
                activeDot={false}
                isAnimationActive={false}
                connectNulls
              />
            ) : null}
            <Line
              yAxisId="kw"
              type="monotone"
              dataKey="yesterday"
              stroke={colors.heroMuted}
              strokeWidth={2}
              dot={false}
              isAnimationActive={false}
              connectNulls
            />
            <Area
              yAxisId="kw"
              type="monotone"
              dataKey="today"
              stroke={colors.sun}
              strokeWidth={2}
              fill="url(#sun-fill)"
              dot={false}
              isAnimationActive={false}
            />
            <Line
              yAxisId="kw"
              type="monotone"
              dataKey="forecast"
              stroke={colors.sun}
              strokeWidth={2}
              strokeDasharray="5 5"
              dot={false}
              isAnimationActive={false}
            />
            {now ? (
              <ReferenceLine
                yAxisId="kw"
                x={now}
                stroke={colors.sun}
                strokeOpacity={0.7}
                label={{ value: 'jetzt', position: 'top', fill: colors.sun, fontSize: 12 }}
              />
            ) : null}
          </ComposedChart>
        </ResponsiveContainer>
      </div>
      {hasSolar || hasLoad ? (
        <p className="mt-2 text-xs text-hero-muted">
          {hasSolar && hasLoad
            ? 'Dünne Linien: Prognose für Deutschland, jeweils im Verhältnis zur eigenen Tagesspitze.'
            : 'Dünne Linie: Prognose für Deutschland, im Verhältnis zur eigenen Tagesspitze.'}{' '}
          Quelle: Energy-Charts.
        </p>
      ) : null}
      <ChartTable
        caption="Geschätzte Leistung zur vollen Stunde"
        head={[
          'Uhrzeit',
          'Heute (kW)',
          'Prognose (kW)',
          'Gestern (kW)',
          ...(showSolar ? ['Solar Deutschland (% der Tagesspitze)'] : []),
          ...(showLoad ? ['Last Deutschland (% der Tagesspitze)'] : []),
        ]}
        rows={rows.filter((row) => row.slot.endsWith(':00')).map((row) => [
          row.slot,
          row.today === null ? '–' : formatNumber(row.today),
          row.forecast === null ? '–' : formatNumber(row.forecast),
          row.yesterday === null ? '–' : formatNumber(row.yesterday),
          ...(showSolar ? [share(row.germanySolar)] : []),
          ...(showLoad ? [share(row.germanyLoad)] : []),
        ])}
      />
    </figure>
  );
}

function LegendItem({ color, label, dashed = false }: { color: string; label: string; dashed?: boolean }) {
  return (
    <span className="inline-flex items-center gap-1.5">
      <svg width="18" height="8" aria-hidden="true">
        <line x1="1" y1="4" x2="17" y2="4" stroke={color} strokeWidth="2" strokeDasharray={dashed ? '4 3' : undefined} strokeLinecap="round" />
      </svg>
      {label}
    </span>
  );
}

// Eigene Strichmuster: Die Linien sind auch ohne Farbe von „Gestern“ (durchgezogen) und „Prognose“ (5 5) zu unterscheiden
const GERMANY_SOLAR_DASH = '9 4';
const GERMANY_LOAD_DASH = '1 4';

/** Legendeneintrag als Schalter; mindestens 44 px hoch, Zustand über aria-pressed und den durchgestrichenen Text */
function LegendToggle({ color, label, dash, pressed, onToggle }: { color: string; label: string; dash: string; pressed: boolean; onToggle: () => void }) {
  return (
    <button
      type="button"
      aria-pressed={pressed}
      onClick={onToggle}
      className={`inline-flex min-h-11 items-center gap-1.5 rounded-full border border-hero-line px-3 hover:text-white ${pressed ? 'text-white' : 'line-through opacity-70'}`}
    >
      <svg width="18" height="8" aria-hidden="true">
        <line x1="1" y1="4" x2="17" y2="4" stroke={color} strokeWidth="2" strokeDasharray={dash} strokeLinecap="round" />
      </svg>
      {label}
    </button>
  );
}

export { ChartTooltip as DayChartTooltip };
