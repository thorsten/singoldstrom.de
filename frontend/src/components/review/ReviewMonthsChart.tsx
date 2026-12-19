import { Bar, BarChart, CartesianGrid, Cell, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { Review } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatNumber } from '../../lib/format';
import { ChartTable } from '../dashboard/ChartTable';
import { monthLabel } from './reviewText';

const SHORT = new Intl.DateTimeFormat('de-DE', { month: 'short', timeZone: 'UTC' });

/** Monatsbalken; bester Monat in Sonnengrün, schwächster gedämpft */
export function ReviewMonthsChart({ review }: { review: Review }) {
  const colors = useThemeColors();
  const data = review.months.map((row) => ({ ...row, label: SHORT.format(new Date(`${row.month}-01T00:00:00Z`)) }));

  return (
    <section aria-labelledby="review-months-heading" className="card">
      <h2 id="review-months-heading" className="text-h2 font-semibold">
        Sonnenstrom je Monat
      </h2>
      <div role="img" aria-label={`Geschätzter Sonnenstrom je Monat ${review.year}`} className="mt-4 h-64 w-full">
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 256 }}>
          <BarChart data={data} margin={{ top: 8, right: 8, bottom: 0, left: -8 }}>
            <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
            <XAxis dataKey="label" tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} />
            <YAxis tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} width={52} />
            <Tooltip
              formatter={(value) => [`${formatNumber(Number(value))} MWh`, 'Sonnenstrom']}
              contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
              itemStyle={{ color: colors.text }}
              separator=": "
            />
            <Bar dataKey="energyMwh" radius={[4, 4, 0, 0]} isAnimationActive={false}>
              {data.map((row) => (
                <Cell
                  key={row.month}
                  fill={row.month === review.bestMonth.month ? colors.sun : row.month === review.worstMonth.month ? colors.muted : colors.bar}
                />
              ))}
            </Bar>
          </BarChart>
        </ResponsiveContainer>
      </div>
      <ChartTable
        caption={`Sonnenstrom je Monat ${review.year}`}
        head={['Monat', 'Sonnenstrom']}
        rows={review.months.map((row) => [monthLabel(row.month), `${formatNumber(row.energyMwh)} MWh`])}
      />
    </section>
  );
}
