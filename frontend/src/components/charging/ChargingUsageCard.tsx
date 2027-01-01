import { CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { isolatedDot } from '../charts/isolatedDot';
import type { ChargingType, ChargingUsage } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatDate, formatNumber } from '../../lib/format';
import { ChartTable } from '../dashboard/ChartTable';
import { groupSentence, usagePercent } from './usageText';

const SERIES: { type: ChargingType; label: string; dash?: string }[] = [
  { type: 'fast', label: 'Schnell' },
  // Gestrichelt: die beiden Linien unterscheiden sich nicht nur in der Farbe
  { type: 'normal', label: 'Normal', dash: '6 4' },
];

/**
 * Auslastung und Verfügbarkeit der Ladepunkte mit Live-Status, gemittelt über Wochen (nie für einzelne Tage:
 * daraus ließen sich einzelne Ladevorgänge ablesen). Unter der Mindestzahl an Tagen nur der Hinweis, ab wann.
 */
export function ChargingUsageCard({ usage }: { usage: ChargingUsage }) {
  const colors = useThemeColors();
  const stroke: Record<ChargingType, string> = { fast: colors.usageFast, normal: colors.normal };
  const series = SERIES.filter((item) => usage.groups[item.type] !== undefined);
  const rows = Array.from({ length: 24 }, (_, hour) => ({
    hour,
    fast: usage.groups.fast?.hours[hour] ?? null,
    normal: usage.groups.normal?.hours[hour] ?? null,
  }));

  return (
    <section aria-labelledby="charging-usage-heading" className="card">
      <h2 id="charging-usage-heading" className="text-h2 font-semibold">
        Auslastung
      </h2>
      {usage.ready && usage.from !== null ? (
        <>
          <div className="mt-2 space-y-1">
            {series.map((item) => {
              const group = usage.groups[item.type];
              return group ? <p key={item.type}>{groupSentence(item.type, group)}</p> : null;
            })}
          </div>
          <h3 className="mt-5 font-semibold">Auslastung nach Tageszeit</h3>
          <ul aria-label="Legende" className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm">
            {series.map((item) => (
              <li key={item.type} className="flex items-center gap-2">
                <svg width="28" height="8" aria-hidden="true">
                  <line x1="0" y1="4" x2="28" y2="4" stroke={stroke[item.type]} strokeWidth="2" {...(item.dash ? { strokeDasharray: item.dash } : {})} />
                </svg>
                {item.label}
              </li>
            ))}
          </ul>
          <div
            role="img"
            aria-label={`Auslastung nach Tageszeit, ${series.map((item) => item.label).join(' und ')}`}
            className="mt-2 h-64 w-full"
          >
            <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 256 }}>
              <LineChart data={rows} margin={{ top: 8, right: 8, bottom: 0, left: -8 }}>
                <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
                <XAxis
                  dataKey="hour"
                  ticks={[0, 3, 6, 9, 12, 15, 18, 21]}
                  tickFormatter={(hour: number) => `${hour} Uhr`}
                  tick={{ fill: colors.muted, fontSize: 12 }}
                  axisLine={false}
                  tickLine={false}
                />
                <YAxis
                  tickFormatter={(share: number) => `${formatNumber(share * 100)} %`}
                  tick={{ fill: colors.muted, fontSize: 12 }}
                  axisLine={false}
                  tickLine={false}
                  width={52}
                  domain={[0, (max: number) => Math.min(1, Math.max(0.1, Math.ceil(max * 10) / 10))]}
                />
                <Tooltip
                  cursor={{ stroke: colors.muted, strokeWidth: 1 }}
                  formatter={(value, name) => [usagePercent(Number(value)), SERIES.find((item) => item.type === name)?.label ?? String(name)]}
                  labelFormatter={(hour) => `${String(hour)}–${Number(hour) + 1} Uhr`}
                  contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
                  itemStyle={{ color: colors.text }}
                  separator=": "
                />
                {series.map((item) => (
                  <Line
                    key={item.type}
                    dataKey={item.type}
                    stroke={stroke[item.type]}
                    strokeWidth={2}
                    {...(item.dash ? { strokeDasharray: item.dash } : {})}
                    dot={isolatedDot(rows, (row) => row[item.type], stroke[item.type])}
                    activeDot={{ r: 4, stroke: colors.surface, strokeWidth: 2 }}
                    connectNulls={false}
                    isAnimationActive={false}
                  />
                ))}
              </LineChart>
            </ResponsiveContainer>
          </div>
          <p className="mt-3 text-sm text-muted">
            Mittel aus {formatNumber(usage.days)} Tagen seit dem {formatDate(usage.from)}, nur Ladepunkte mit Live-Status. Quelle: MobiData BW.{' '}
            <a href="/methodik#ladesaeulen" className="underline">
              Wie die Auslastung entsteht
            </a>
          </p>
          <ChartTable
            caption="Auslastung nach Tageszeit"
            head={['Uhrzeit', ...series.map((item) => item.label)]}
            rows={rows.map((row) => [
              `${row.hour} Uhr`,
              ...series.map((item) => {
                const share = row[item.type];
                return share === null ? '–' : usagePercent(share);
              }),
            ])}
          />
        </>
      ) : (
        <p className="mt-2">
          {usage.readyFrom === null
            ? `Die Auswertung erscheint, sobald ${formatNumber(usage.minDays)} Tage Daten vorliegen.`
            : `Die Auswertung erscheint ab dem ${formatDate(usage.readyFrom)}, sobald ${formatNumber(usage.minDays)} Tage Daten vorliegen.`}
        </p>
      )}
    </section>
  );
}
