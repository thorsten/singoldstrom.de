import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { BuildoutYear } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatNumber } from '../../lib/format';
import { ChartTable } from '../dashboard/ChartTable';

/** Öffentliche Ladepunkte insgesamt je Jahr (Ladesäulenregister), als Gegenstück zum E-Auto-Anteil */
export function ChargePointsCard({ years, fromYear = 2015 }: { years: BuildoutYear[]; fromYear?: number }) {
  const colors = useThemeColors();
  const visible = years.filter((year) => year.year >= fromYear);
  const last = visible[visible.length - 1];

  return (
    <section aria-labelledby="charge-points-heading" className="card flex flex-col">
      <h2 id="charge-points-heading" className="text-h2 font-semibold">
        Ladepunkte im Zeitverlauf
      </h2>
      <p className="mt-2">
        {formatNumber(last?.cumulativeChargePoints ?? 0)} öffentliche Ladepunkte im Umkreis, {formatNumber(last?.cumulativeChargingKw ?? 0)} kW
        Ladeleistung.
      </p>
      <div role="img" aria-label={`Öffentliche Ladepunkte insgesamt seit ${fromYear}`} className="mt-4 h-64 w-full">
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 256 }}>
          <BarChart data={visible} margin={{ top: 8, right: 0, bottom: 0, left: -8 }} barCategoryGap={2}>
            <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
            <XAxis dataKey="year" tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} interval="preserveStartEnd" />
            <YAxis tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} width={40} allowDecimals={false} />
            <Tooltip
              cursor={{ fill: colors.line, opacity: 0.4 }}
              formatter={(value) => [formatNumber(Number(value)), 'Ladepunkte']}
              labelFormatter={(year) => `Jahr ${String(year)}`}
              contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
              itemStyle={{ color: colors.text }}
              separator=": "
            />
            <Bar dataKey="cumulativeChargePoints" fill={colors.teal} radius={[4, 4, 0, 0]} isAnimationActive={false} />
          </BarChart>
        </ResponsiveContainer>
      </div>
      <p className="mt-3 text-sm text-muted">Laut Ladesäulenregister der Bundesnetzagentur, nach Inbetriebnahmejahr.</p>
      <ChartTable
        caption="Öffentliche Ladepunkte insgesamt je Jahr"
        head={['Jahr', 'Ladepunkte', 'Ladeleistung (kW)']}
        rows={visible.map((year) => [year.year, formatNumber(year.cumulativeChargePoints), formatNumber(year.cumulativeChargingKw)])}
      />
    </section>
  );
}
