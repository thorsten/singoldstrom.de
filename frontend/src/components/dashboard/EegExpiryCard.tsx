import { Bar, BarChart, CartesianGrid, Cell, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { EegExpiry } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatNumber, formatPeak, formatPercent } from '../../lib/format';
import { ChartTable } from './ChartTable';

const units = (count: number): string => `${formatNumber(count)} ${count === 1 ? 'Anlage' : 'Anlagen'}`;

/** Wie viel Solarleistung in welchem Jahr aus der EEG-Förderung fällt, gerechnet aus dem Inbetriebnahmejahr */
export function EegExpiryCard({ data }: { data: EegExpiry }) {
  const colors = useThemeColors();
  if (data.years.length === 0) {
    return null;
  }
  const first = data.years[0]?.year;
  const last = data.years[data.years.length - 1]?.year;
  const share = data.totalKwp > 0 ? data.outlook.kwp / data.totalKwp : 0;

  return (
    <section aria-labelledby="eeg-expiry-heading" className="card flex flex-col">
      <h2 id="eeg-expiry-heading" className="text-h2 font-semibold">
        Ende der EEG-Förderung
      </h2>
      <p className="mt-3 font-display text-4xl font-semibold tabular-nums">{formatPeak(data.outlook.kwp)}</p>
      <p className="mt-1 text-muted">
        fallen bis Ende {data.outlook.untilYear} aus der Förderung: {units(data.outlook.units)}, {formatPercent(share)} der Leistung
      </p>
      <p className="mt-2 text-sm">
        {data.expired.units > 0
          ? `Schon ausgelaufen ist die Förderung für ${formatPeak(data.expired.kwp)} (${units(data.expired.units)}).`
          : 'Bisher ist noch keine Förderung ausgelaufen.'}
      </p>
      <div
        role="img"
        aria-label={`Solarleistung je Jahr, in dem die EEG-Förderung endet, ${first} bis ${last}. Vergangene Jahre sind grau.`}
        className="mt-4 h-48 w-full"
      >
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 480, height: 192 }}>
          <BarChart data={data.years} margin={{ top: 8, right: 0, bottom: 0, left: -8 }} barCategoryGap={2}>
            <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
            <XAxis dataKey="year" tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} interval="preserveStartEnd" />
            <YAxis
              tick={{ fill: colors.muted, fontSize: 12 }}
              tickFormatter={(value: number) => formatNumber(value)}
              axisLine={false}
              tickLine={false}
              width={52}
            />
            <Tooltip
              formatter={(value) => [`${formatNumber(Number(value))} kWp`, 'Förderung endet']}
              contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
              itemStyle={{ color: colors.text }}
              separator=": "
            />
            <Bar dataKey="kwp" radius={[4, 4, 0, 0]} isAnimationActive={false}>
              {data.years.map((year) => (
                <Cell key={year.year} fill={year.year < data.currentYear ? colors.muted : colors.bar} />
              ))}
            </Bar>
          </BarChart>
        </ResponsiveContainer>
      </div>
      <p className="mt-3 text-sm text-muted">
        Die feste Vergütung nach dem EEG läuft im Jahr der Inbetriebnahme und {formatNumber(data.fundingYears)} weitere Jahre, also bis
        zum 31. Dezember. Wir rechnen allein mit dem Inbetriebnahmedatum aus dem Marktstammdatenregister; ob eine Anlage tatsächlich
        gefördert wird, wissen wir nicht. Balkonkraftwerke zählen nicht mit. Danach laufen die Anlagen meist weiter: Der Strom wird
        selbst genutzt oder ohne feste Vergütung eingespeist.
      </p>
      <ChartTable
        caption="Solarleistung je Jahr, in dem die EEG-Förderung endet"
        head={['Jahr', 'Leistung', 'Anlagen']}
        rows={data.years.map((year) => [String(year.year), formatPeak(year.kwp), formatNumber(year.units)])}
      />
    </section>
  );
}
