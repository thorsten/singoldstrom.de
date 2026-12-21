import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { StorageDetails } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatNumber, formatPercent, formatPower } from '../../lib/format';
import { ChartTable } from './ChartTable';

/** So viele Jahre zeigt das Diagramm; die Tabelle nennt alle */
const CHART_YEARS = 10;

const kwh = (value: number): string => `${formatNumber(value, 1)} kWh`;
const dash = (value: number | null, format: (value: number) => string): string => (value === null ? '–' : format(value));

/**
 * „Batteriespeicher im Detail“: neue Speicher im Verhältnis zu neuen Solaranlagen je Jahr, dazu Größe und Leistung.
 * Kein „Anteil der Anlagen mit Speicher“: das Register verknüpft nur einen Teil der Speicher mit ihrer Anlage.
 */
export function StorageCard({ data }: { data: StorageDetails }) {
  const colors = useThemeColors();
  if (data.years.length === 0) {
    return null;
  }
  const latest = data.years.findLast((year) => year.perHundredPvUnits !== null);
  const chart = data.years.slice(-CHART_YEARS).map((year) => ({ year: year.year, ratio: year.perHundredPvUnits ?? 0 }));
  const facts: [string, string][] = [
    ['Typische Größe (Median)', dash(data.medianKwh, kwh)],
    ['Speicher je kWp Solarleistung', dash(data.kwhPerKwp, (value) => `${formatNumber(value, 2)} kWh`)],
    ['Leistung aller Speicher', formatPower(data.powerKw)],
  ];

  return (
    <section aria-labelledby="storage-heading" className="card flex flex-col">
      <h2 id="storage-heading" className="text-h2 font-semibold">
        Batteriespeicher im Detail
      </h2>
      {latest && latest.perHundredPvUnits !== null ? (
        <>
          <p className="mt-3 font-display text-4xl font-semibold tabular-nums">{formatNumber(latest.perHundredPvUnits)}</p>
          <p className="mt-1 text-muted">
            neue Speicher je 100 neue Solaranlagen im Jahr {latest.year}: {formatNumber(latest.added)} Speicher,{' '}
            {formatNumber(latest.addedPvUnits)} Anlagen
          </p>
        </>
      ) : null}
      <dl className="mt-4 grid grid-cols-1 gap-x-8 gap-y-3 sm:grid-cols-3">
        {facts.map(([label, value]) => (
          <div key={label}>
            <dt className="text-sm text-muted">{label}</dt>
            <dd className="font-display text-xl font-semibold tabular-nums">{value}</dd>
          </div>
        ))}
      </dl>
      <div
        role="img"
        aria-label={`Neue Speicher je 100 neue Solaranlagen pro Jahr, ${chart[0]?.year} bis ${chart[chart.length - 1]?.year}`}
        className="mt-4 h-48 w-full"
      >
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 480, height: 192 }}>
          <BarChart data={chart} margin={{ top: 8, right: 0, bottom: 0, left: -8 }} barCategoryGap={2}>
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
              formatter={(value) => [formatNumber(Number(value)), 'Speicher je 100 Anlagen']}
              contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
              itemStyle={{ color: colors.text }}
              separator=": "
            />
            <Bar dataKey="ratio" fill={colors.bar} radius={[4, 4, 0, 0]} isAnimationActive={false} />
          </BarChart>
        </ResponsiveContainer>
      </div>
      <p className="mt-3 text-sm text-muted">
        Verglichen werden die Speicher und die Solaranlagen, die im selben Jahr in Betrieb gingen, ohne Balkonkraftwerke. Der Wert
        kann über 100 liegen, wenn viele Speicher nachgerüstet werden. Es ist nicht der Anteil der Anlagen mit Speicher: Das
        Marktstammdatenregister verknüpft nur {formatPercent(data.linkedShare)} der Speicher mit ihrer Solaranlage. Die typische
        Größe ist der Median: Die Hälfte der Speicher ist kleiner, die Hälfte größer. Wir nennen sie erst ab{' '}
        {formatNumber(data.minGroup)} Speichern, damit sich kein einzelner Speicher ablesen lässt.
      </p>
      <ChartTable
        caption="Neue Batteriespeicher und neue Solaranlagen je Jahr"
        head={['Jahr', 'Neue Speicher', 'Neue Solaranlagen', 'Speicher je 100 Anlagen', 'Typische Größe']}
        rows={data.years.map((year) => [
          String(year.year),
          formatNumber(year.added),
          formatNumber(year.addedPvUnits),
          dash(year.perHundredPvUnits, (value) => formatNumber(value, 1)),
          dash(year.medianKwh, kwh),
        ])}
      />
    </section>
  );
}
