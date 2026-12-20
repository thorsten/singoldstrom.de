import { Area, CartesianGrid, ComposedChart, Line, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { Generation } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatEnergy, formatNumber, formatPower } from '../../lib/format';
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
  const hydro = value('hydro');

  return (
    <div className="rounded-tile border border-hero-line bg-hero px-3 py-2 text-sm text-white shadow-lg">
      <p className="font-semibold tabular-nums">{String(label)} Uhr</p>
      {today !== null ? (
        <p className="tabular-nums">
          {value('today') !== null ? 'Heute' : 'Prognose'}: {formatPower(today)}
        </p>
      ) : null}
      {yesterday !== null ? <p className="tabular-nums text-hero-muted">Gestern: {formatPower(yesterday)}</p> : null}
      {hydro !== null ? <p className="tabular-nums">Wasserkraft: {formatPower(hydro)}</p> : null}
    </div>
  );
}

export function DayChart({ generation, hydro = [] }: { generation: Generation; hydro?: readonly { time: string; kw: number }[] | undefined }) {
  const colors = useThemeColors();
  const rows = buildDayRows(generation, hydro);
  const withHydro = hydro.length > 0;
  const lastHydro = hydro[hydro.length - 1];
  const now = nowSlot(generation);
  const { totals } = generation;
  const label =
    `Geschätzte PV-Erzeugung heute im Tagesverlauf: Spitze ${formatPower(totals.peakKw)}, ` +
    `Ertrag heute ${formatEnergy(totals.kwh)} inklusive Prognose, gestern ${formatEnergy(totals.previousKwh)}.` +
    (lastHydro ? ` Wasserkraft zuletzt ${formatPower(lastHydro.kw)} (Schätzung aus Abflusspegeln).` : '');

  return (
    <figure className="rounded-card bg-hero-chart p-5 text-white sm:p-6">
      <figcaption className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
        <span className="font-display text-lg font-semibold">Tagesverlauf</span>
        <span className="flex flex-wrap gap-4 text-sm text-hero-muted" aria-hidden="true">
          <LegendItem color={colors.sun} label="Heute" />
          <LegendItem color={colors.sun} label="Prognose" dashed />
          <LegendItem color={colors.heroMuted} label="Gestern" />
          {withHydro ? <LegendItem color={colors.hydro} label="Wasserkraft" /> : null}
        </span>
      </figcaption>
      <div role="img" aria-label={label} className="h-60 w-full sm:h-72">
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 260 }}>
          <ComposedChart data={rows} margin={{ top: 22, right: 12, bottom: 0, left: -12 }}>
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
              tick={{ fill: colors.heroMuted, fontSize: 12 }}
              tickFormatter={(value: number) => formatNumber(value)}
              axisLine={false}
              tickLine={false}
              width={56}
            />
            <Tooltip content={<ChartTooltip />} cursor={{ stroke: colors.heroMuted, strokeWidth: 1 }} />
            <Line
              type="monotone"
              dataKey="yesterday"
              stroke={colors.heroMuted}
              strokeWidth={2}
              dot={false}
              isAnimationActive={false}
              connectNulls
            />
            <Area
              type="monotone"
              dataKey="today"
              stroke={colors.sun}
              strokeWidth={2}
              fill="url(#sun-fill)"
              dot={false}
              isAnimationActive={false}
            />
            <Line
              type="monotone"
              dataKey="forecast"
              stroke={colors.sun}
              strokeWidth={2}
              strokeDasharray="5 5"
              dot={false}
              isAnimationActive={false}
            />
            {withHydro ? (
              <Line type="monotone" dataKey="hydro" stroke={colors.hydro} strokeWidth={2} dot={false} isAnimationActive={false} connectNulls />
            ) : null}
            {now ? (
              <ReferenceLine
                x={now}
                stroke={colors.sun}
                strokeOpacity={0.7}
                label={{ value: 'jetzt', position: 'top', fill: colors.sun, fontSize: 12 }}
              />
            ) : null}
          </ComposedChart>
        </ResponsiveContainer>
      </div>
      <ChartTable
        caption="Geschätzte Leistung zur vollen Stunde"
        head={['Uhrzeit', 'Heute (kW)', 'Prognose (kW)', 'Gestern (kW)', ...(withHydro ? ['Wasserkraft (kW)'] : [])]}
        rows={rows.filter((row) => row.slot.endsWith(':00')).map((row) => [
          row.slot,
          row.today === null ? '–' : formatNumber(row.today),
          row.forecast === null ? '–' : formatNumber(row.forecast),
          row.yesterday === null ? '–' : formatNumber(row.yesterday),
          ...(withHydro ? [row.hydro === null ? '–' : formatNumber(row.hydro)] : []),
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

export { ChartTooltip as DayChartTooltip };
