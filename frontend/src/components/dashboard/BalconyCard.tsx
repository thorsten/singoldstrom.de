import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { Balcony } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatNumber, formatPeak, formatPercent } from '../../lib/format';
import { ChartTable } from './ChartTable';

/** Balkonkraftwerke als eigene Kennzahl: Anzahl, Leistung, Zubau pro Jahr und der Weg zur Anmeldung */
export function BalconyCard({ data }: { data: Balcony }) {
  const colors = useThemeColors();
  if (data.units === 0) {
    return null;
  }
  const first = data.byYear[0]?.year;

  return (
    <section aria-labelledby="balcony-heading" className="card flex flex-col">
      <h2 id="balcony-heading" className="text-h2 font-semibold">
        Balkonkraftwerke
      </h2>
      <p className="mt-3 font-display text-4xl font-semibold tabular-nums">{formatNumber(data.units)}</p>
      <p className="mt-1 text-muted">
        {data.kwp === null ? null : `${formatPeak(data.kwp)} · `}
        <span>+{formatNumber(data.addedThisYear)} in diesem Jahr</span>
      </p>
      <p className="mt-2 text-sm">Das sind {formatPercent(data.shareOfUnits)} aller Solaranlagen in der Stadt, gezählt nach Anzahl.</p>
      {first !== undefined ? (
        <div role="img" aria-label={`Neue Balkonkraftwerke je Jahr seit ${first}`} className="mt-4 h-40 w-full">
          <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 320, height: 160 }}>
            <BarChart data={data.byYear} margin={{ top: 8, right: 8, bottom: 0, left: -16 }}>
              <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
              <XAxis dataKey="year" tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} />
              <YAxis tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} allowDecimals={false} width={40} />
              <Tooltip
                formatter={(value) => [formatNumber(Number(value)), 'Neue Geräte']}
                contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
                itemStyle={{ color: colors.text }}
                separator=": "
              />
              <Bar dataKey="added" fill={colors.bar} radius={[4, 4, 0, 0]} isAnimationActive={false} />
            </BarChart>
          </ResponsiveContainer>
        </div>
      ) : null}
      <p className="mt-3 text-sm text-muted">
        Gezählt sind nur im Marktstammdatenregister gemeldete Geräte; tatsächlich sind es mehr. Die Leistung eines Jahres zeigen wir erst ab{' '}
        {formatNumber(data.minGroup)} Geräten.
      </p>
      <a className="mt-3 inline-flex min-h-11 items-center font-semibold underline" href="/meine-anlage">
        Balkonkraftwerk anmelden
      </a>
      <ChartTable
        caption="Neue Balkonkraftwerke je Jahr"
        head={['Jahr', 'Neue Geräte', 'Leistung']}
        rows={data.byYear.map((row) => [String(row.year), formatNumber(row.added), row.addedKwp === null ? '–' : formatPeak(row.addedKwp)])}
      />
    </section>
  );
}
