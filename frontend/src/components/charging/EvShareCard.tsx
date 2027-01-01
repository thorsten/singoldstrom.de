import { CartesianGrid, Legend, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { isolatedDot } from '../charts/isolatedDot';
import type { EvShare } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatDate, formatNumber } from '../../lib/format';
import { ChartTable } from '../dashboard/ChartTable';
import { evShareSentence } from './evShareText';

/** „2026-10“ → „Q4 2026“ */
export function quarterLabel(period: string): string {
  const [year, month] = period.split('-');
  return `Q${Math.ceil(Number(month) / 3)} ${year ?? ''}`;
}

/**
 * Anteil der Pkw mit Elektroantrieb (KBA) für Schwabmünchen und die Nachbargemeinden. Schwabmünchen kräftig,
 * Nachbarn gedämpft. Kein „E-Autos pro Ladepunkt“: absolute Zahlen gibt es auf Gemeindeebene nicht.
 */
export function EvShareCard({ data }: { data: EvShare }) {
  const colors = useThemeColors();
  const primary = data.series.find((series) => series.ags === data.primaryAgs) ?? data.series[0];
  const sentence = primary ? evShareSentence(primary) : null;
  if (!primary || sentence === null) {
    return null;
  }

  const periods = [...new Set(data.series.flatMap((series) => series.points.map((point) => point.period)))].sort();
  const rows = periods.map((period) => {
    const row: Record<string, number | string> = { period: quarterLabel(period) };
    for (const series of data.series) {
      const point = series.points.find((item) => item.period === period);
      if (point) {
        row[series.ags] = point.share;
      }
    }
    return row;
  });
  const visible = data.series.filter((series) => series.points.length > 0);

  return (
    <section aria-labelledby="ev-share-heading" className="card flex flex-col">
      <h2 id="ev-share-heading" className="text-h2 font-semibold">
        E-Autos in {primary.name}
      </h2>
      <p className="mt-2">{sentence}</p>
      <div role="img" aria-label={`Anteil der Pkw mit Elektroantrieb seit ${quarterLabel(periods[0] ?? '')}`} className="mt-4 h-64 w-full">
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 256 }}>
          <LineChart data={rows} margin={{ top: 8, right: 8, bottom: 0, left: -8 }}>
            <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
            <XAxis dataKey="period" tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} interval="preserveStartEnd" />
            <YAxis
              tick={{ fill: colors.muted, fontSize: 12 }}
              tickFormatter={(value: number) => `${formatNumber(value)} %`}
              axisLine={false}
              tickLine={false}
              width={52}
            />
            <Tooltip
              formatter={(value, name) => [`${formatNumber(Number(value), 1)} %`, data.series.find((series) => series.ags === name)?.name ?? String(name)]}
              contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
              itemStyle={{ color: colors.text }}
              separator=": "
            />
            <Legend formatter={(value: string) => data.series.find((series) => series.ags === value)?.name ?? value} />
            {visible.map((series) => (
              <Line
                key={series.ags}
                dataKey={series.ags}
                stroke={series.ags === primary.ags ? colors.sun : colors.muted}
                strokeWidth={series.ags === primary.ags ? 3 : 1.5}
                dot={isolatedDot(rows, (row) => (typeof row[series.ags] === 'number' ? row[series.ags] as number : null), series.ags === primary.ags ? colors.sun : colors.muted, true)}
                connectNulls
                isAnimationActive={false}
              />
            ))}
          </LineChart>
        </ResponsiveContainer>
      </div>
      <p className="mt-3 text-sm text-muted">
        Elektro umfasst reine E-Autos, Plug-in-Hybride und Brennstoffzelle. Gezählt wird am Zulassungsort, Firmenflotten können kleine
        Gemeinden verzerren. Quelle: Kraftfahrt-Bundesamt{data.fetchedAt ? `, Stand ${formatDate(data.fetchedAt)}` : ''}.
      </p>
      <ChartTable
        caption="Anteil der Pkw mit Elektroantrieb je Quartal"
        head={['Quartal', ...visible.map((series) => series.name)]}
        rows={rows.map((row) => [
          String(row.period),
          ...visible.map((series) => {
            const value = row[series.ags];
            return typeof value === 'number' ? `${formatNumber(value, 1)} %` : '–';
          }),
        ])}
      />
    </section>
  );
}
