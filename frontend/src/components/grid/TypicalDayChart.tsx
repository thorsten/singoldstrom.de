import { CartesianGrid, Line, LineChart, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { GridPrices } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatNumber } from '../../lib/format';
import { ChartTable } from '../dashboard/ChartTable';
import { formatCents } from './priceScale';
import { typicalLabel, typicalRows, type TypicalRow } from './priceSummary';

const HOUR_TICKS = ['00:00', '06:00', '12:00', '18:00'];

interface TooltipEntry {
  dataKey?: unknown;
  value?: unknown;
}

function ChartTooltip({ active, payload, label }: { active?: boolean; payload?: readonly TooltipEntry[]; label?: unknown }) {
  if (!active || !payload || payload.length === 0) {
    return null;
  }
  const value = (key: keyof TypicalRow): number | null => {
    const entry = payload.find((item) => item.dataKey === key);
    return typeof entry?.value === 'number' ? entry.value : null;
  };
  const typical = value('typical');
  const today = value('today');

  return (
    <div className="rounded-tile border border-hero-line bg-hero px-3 py-2 text-sm text-white shadow-lg">
      <p className="font-semibold tabular-nums">{String(label)} Uhr</p>
      {today !== null ? <p className="tabular-nums">Heute: {formatCents(today)}</p> : null}
      {typical !== null ? <p className="tabular-nums text-hero-muted">Typisch: {formatCents(typical)}</p> : null}
    </div>
  );
}

function LegendItem({ color, label }: { color: string; label: string }) {
  return (
    <span className="inline-flex items-center gap-1.5">
      <svg width="18" height="8" aria-hidden="true">
        <line x1="1" y1="4" x2="17" y2="4" stroke={color} strokeWidth="2" strokeLinecap="round" />
      </svg>
      {label}
    </span>
  );
}

/**
 * „Typischer Tag“: Durchschnittspreis je Viertelstunde über die letzten Tage als Kurve, die Preise von heute darüber.
 * Eine Achse in ct/kWh; die Rechnung kommt aus der API (typicalDay).
 */
export function TypicalDayChart({ typicalDay, days }: { typicalDay: GridPrices['typicalDay']; days: number }) {
  const colors = useThemeColors();
  const rows = typicalRows(typicalDay);
  const hasNegative = rows.some((row) => (row.typical ?? 0) < 0 || (row.today ?? 0) < 0);

  return (
    <figure className="mt-8">
      <figcaption className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
        <span className="font-display text-lg font-semibold">Der typische Tag</span>
        <span className="flex flex-wrap gap-4 text-sm text-muted" aria-hidden="true">
          <LegendItem color={colors.teal} label="Heute" />
          <LegendItem color={colors.muted} label={`Mittel der ${days} Tage`} />
        </span>
      </figcaption>
      <div role="img" aria-label={typicalLabel(rows, days)} className="h-52 w-full sm:h-60">
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 220 }}>
          <LineChart data={rows} margin={{ top: 8, right: 12, bottom: 0, left: -12 }}>
            <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
            <XAxis dataKey="slot" ticks={HOUR_TICKS} tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} />
            <YAxis
              tick={{ fill: colors.muted, fontSize: 12 }}
              tickFormatter={(value: number) => formatNumber(value)}
              axisLine={false}
              tickLine={false}
              width={52}
              unit=" ct"
            />
            <Tooltip content={<ChartTooltip />} cursor={{ stroke: colors.muted, strokeWidth: 1 }} />
            {hasNegative ? <ReferenceLine y={0} stroke={colors.muted} strokeWidth={1} /> : null}
            <Line type="monotone" dataKey="typical" stroke={colors.muted} strokeWidth={2} dot={false} isAnimationActive={false} connectNulls />
            <Line type="monotone" dataKey="today" stroke={colors.teal} strokeWidth={2} dot={false} isAnimationActive={false} />
          </LineChart>
        </ResponsiveContainer>
      </div>
      <p className="mt-2 max-w-prose text-sm text-muted">
        Die graue Kurve ist der Durchschnittspreis jeder Viertelstunde über die letzten {days} Tage, die farbige der heutige Tag.
      </p>
      <ChartTable
        caption="Typischer Tag: Preis zur vollen Stunde"
        head={['Uhrzeit', 'Mittel (ct/kWh)', 'Heute (ct/kWh)']}
        rows={rows
          .filter((row) => row.slot.endsWith(':00'))
          .map((row) => [row.slot, row.typical === null ? '–' : formatNumber(row.typical, 1), row.today === null ? '–' : formatNumber(row.today, 1)])}
      />
    </figure>
  );
}

export { ChartTooltip as TypicalDayTooltip };
