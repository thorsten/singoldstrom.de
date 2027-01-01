import { useQueryParam } from '../../hooks/useQueryParam';
import { Bar, BarChart, CartesianGrid, Cell, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { BuildoutYear, LatestChanges } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatNumber, formatPeak } from '../../lib/format';
import { ChartTable } from './ChartTable';
import { NewThisWeek } from './NewThisWeek';

type Mode = 'added' | 'cumulative' | 'charging';

/** `param`: Wert von `?ausbau=` in der Adresse; „Pro Jahr“ steht ohne Parameter */
const MODES: { key: Mode; param: string | null; label: string; series: string; unit: string }[] = [
  { key: 'added', param: null, label: 'Pro Jahr', series: 'PV-Zubau', unit: 'kWp' },
  { key: 'cumulative', param: 'gesamt', label: 'Gesamt', series: 'PV gesamt', unit: 'kWp' },
  { key: 'charging', param: 'ladeleistung', label: 'Ladeleistung', series: 'Ladeleistung gesamt', unit: 'kW' },
];

/** null: der Wert ist zurückgehalten, weil er eine einzelne Anlage verraten würde; der Balken fehlt dann */
const VALUE: Record<Mode, (year: BuildoutYear) => number | null> = {
  added: (year) => year.addedKwp,
  cumulative: (year) => year.cumulativeKwp,
  charging: (year) => year.cumulativeChargingKw,
};

/**
 * Balken je Jahr, laufendes Jahr in Hellgrün. Zubau und Gesamtleistung teilen sich keine Achse
 * (keine Doppelachse), deshalb ein Umschalter.
 */
export function BuildoutChart({
  years,
  currentYear,
  fromYear = 2005,
  latestChanges = null,
}: {
  years: BuildoutYear[];
  currentYear: number;
  fromYear?: number;
  latestChanges?: LatestChanges | null;
}) {
  const colors = useThemeColors();
  const [modeParam, setModeParam] = useQueryParam('ausbau');
  const mode: Mode = MODES.find((item) => item.param !== null && item.param === modeParam)?.key ?? 'added';
  const visible = years.filter((year) => year.year >= fromYear);
  const valueOf = VALUE[mode];
  const current = MODES.find((item) => item.key === mode);
  const best = visible.reduce<BuildoutYear | null>((top, year) => (top === null || (year.addedKwp ?? 0) > (top.addedKwp ?? 0) ? year : top), null);
  const lastTotal = visible.findLast((year) => year.cumulativeKwp !== null)?.cumulativeKwp ?? 0;
  const last = visible[visible.length - 1];
  const labels: Record<Mode, string> = {
    added: `PV-Zubau pro Jahr seit ${fromYear}. Stärkstes Jahr ${best?.year ?? '–'} mit ${formatPeak(best?.addedKwp ?? 0)}.`,
    cumulative: `Installierte PV-Leistung insgesamt, zuletzt ${formatPeak(lastTotal)}.`,
    charging: `Leistung der öffentlichen Ladepunkte insgesamt, zuletzt ${formatNumber(last?.cumulativeChargingKw ?? 0)} kW an ${formatNumber(last?.cumulativeChargePoints ?? 0)} Ladepunkten.`,
  };
  const label = labels[mode];

  return (
    <section aria-labelledby="buildout-heading" className="card flex flex-col">
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 id="buildout-heading" className="text-h2 font-semibold">
          Ausbau
        </h2>
        <div role="group" aria-label="Darstellung" className="flex w-full gap-1 rounded-full bg-track p-1 sm:w-auto">
          {MODES.map((item) => (
            <button
              key={item.key}
              type="button"
              aria-pressed={mode === item.key}
              onClick={() => setModeParam(item.param)}
              className={`min-h-11 flex-auto rounded-full px-3 py-1 text-sm leading-tight font-semibold sm:flex-none sm:px-4 ${mode === item.key ? 'bg-btn text-btn-text' : 'text-muted hover:text-text'}`}
            >
              {item.label}
            </button>
          ))}
        </div>
      </div>
      <NewThisWeek changes={latestChanges} />
      <div role="img" aria-label={label} className="h-64 w-full">
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 256 }}>
          <BarChart data={visible} margin={{ top: 8, right: 0, bottom: 0, left: -8 }} barCategoryGap={2}>
            <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
            <XAxis dataKey="year" tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} interval="preserveStartEnd" />
            <YAxis
              tick={{ fill: colors.muted, fontSize: 12 }}
              tickFormatter={(value: number) => formatNumber(value)}
              axisLine={false}
              tickLine={false}
              width={60}
              unit=""
            />
            <Tooltip
              cursor={{ fill: colors.line, opacity: 0.4 }}
              formatter={(value) => [`${formatNumber(Number(value))} ${current?.unit ?? ''}`, current?.series ?? '']}
              labelFormatter={(year) => `Jahr ${String(year)}`}
              contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
              // Balken färben sich per Cell, ohne itemStyle nimmt Recharts für die Zeile Schwarz (im Dunkelmodus unlesbar)
              itemStyle={{ color: colors.text }}
              separator=": "
            />
            <Bar dataKey={valueOf} isAnimationActive={false} name={current?.series ?? ''}>
              {visible.map((year) => (
                <Cell key={year.year} fill={year.year === currentYear ? colors.sun : colors.bar} />
              ))}
            </Bar>
          </BarChart>
        </ResponsiveContainer>
      </div>
      <p className="mt-3 text-sm text-muted">
        {mode === 'charging' ? 'kW, laut Ladesäulenregister.' : 'kWp, laut Marktstammdatenregister.'} Hellgrün: laufendes Jahr {currentYear}.
      </p>
      <ChartTable
        caption="PV-Ausbau je Jahr"
        head={['Jahr', 'Zubau (kWp)', 'Gesamt (kWp)', 'Neue Anlagen', 'Neue Speicher (kWh)', 'Ladeleistung gesamt (kW)']}
        rows={visible.map((year) => [
          year.year,
          year.addedKwp === null ? '–' : formatNumber(year.addedKwp, 1),
          year.cumulativeKwp === null ? '–' : formatNumber(year.cumulativeKwp, 1),
          formatNumber(year.addedUnits),
          year.addedStorageKwh === null ? '–' : formatNumber(year.addedStorageKwh, 1),
          formatNumber(year.cumulativeChargingKw),
        ])}
      />
    </section>
  );
}
