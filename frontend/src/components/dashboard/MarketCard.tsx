import { useQueryParam } from '../../hooks/useQueryParam';
import { Bar, BarChart, CartesianGrid, Cell, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { Market, MarketDay, MarketMonth } from '../../api/types';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatDuration, formatEnergy, formatEuro, formatNumber } from '../../lib/format';
import { ChartTable } from './ChartTable';

type Mode = 'month' | 'year';

interface Row {
  key: string;
  label: string;
  tableLabel: string;
  valueEur: number;
  energyKwh: number;
  negativeHours: number;
  state: 'complete' | 'running' | 'incomplete';
}

const monthName = (isoMonth: string): string =>
  new Date(`${isoMonth}-01T12:00:00`).toLocaleDateString('de-DE', { month: 'long', year: 'numeric' });

const centsPerKwh = (row: Row): string => (row.energyKwh > 0 ? `${formatNumber((row.valueEur / row.energyKwh) * 100, 1)} ct/kWh` : '–');

function dayRow(day: MarketDay, today: string): Row {
  const label = `${day.date.slice(8, 10)}.${day.date.slice(5, 7)}.`;
  const state = day.date === today ? 'running' : day.complete ? 'complete' : 'incomplete';
  const suffix = state === 'running' ? ' (läuft noch)' : state === 'incomplete' ? ' (unvollständig)' : '';
  return { key: day.date, label: String(Number(day.date.slice(8, 10))), tableLabel: `${label}${suffix}`, valueEur: day.valueEur, energyKwh: day.energyKwh, negativeHours: day.negativeHours, state };
}

function monthRow(month: MarketMonth, current: string): Row {
  return {
    key: month.month,
    label: new Date(`${month.month}-01T12:00:00`).toLocaleDateString('de-DE', { month: 'short' }),
    tableLabel: monthName(month.month),
    valueEur: month.valueEur,
    energyKwh: month.energyKwh,
    negativeHours: month.negativeHours,
    state: month.month === current ? 'running' : 'complete',
  };
}

function Figures({ today }: { today: MarketDay | null }) {
  return (
    <div className="mt-6 grid grid-cols-[minmax(0,1fr)] gap-6 min-[900px]:grid-cols-2">
      <div>
        <h3 className="text-sm font-semibold text-muted">Marktwert heute bisher</h3>
        <p data-testid="market-value" className="mt-1 font-display text-3xl font-semibold tabular-nums">
          {today ? `≈ ${formatEuro(today.valueEur)}` : '–'}
        </p>
        {today ? <p className="mt-1 text-sm text-muted">bei {formatEnergy(today.energyKwh)} geschätzter Erzeugung</p> : null}
      </div>
      <div>
        <h3 className="text-sm font-semibold text-muted">Negative Preise heute</h3>
        {today === null ? (
          <p data-testid="market-negative" className="mt-1 font-display text-3xl font-semibold tabular-nums">
            –
          </p>
        ) : today.negativeHours > 0 ? (
          <>
            <p data-testid="market-negative" className="mt-1 font-display text-3xl font-semibold tabular-nums">
              {formatDuration(today.negativeHours)}
            </p>
            <p className="mt-1 text-sm text-muted">dabei {formatEnergy(today.negativeEnergyKwh)} erzeugt</p>
          </>
        ) : (
          <p data-testid="market-negative" className="mt-1 font-display text-3xl font-semibold">
            Heute keine negativen Preise
          </p>
        )}
      </div>
    </div>
  );
}

/**
 * „Sonnenstrom am Strommarkt“: geschätzter Marktwert und negative Preise heute, darunter der Marktwert pro Tag im
 * laufenden Monat (Balken `bar`, heute `sun` wie beim Ausbau, unvollständige Tage schraffiert) und ab zwei Monaten
 * Daten pro Monat.
 */
export function MarketCard({ market }: { market: Market }) {
  const colors = useThemeColors();
  // `?markt=jahr` in der Adresse; „Monat“ steht ohne Parameter
  const [modeParam, setModeParam] = useQueryParam('markt');
  const mode: Mode = modeParam === 'jahr' ? 'year' : 'month';
  // Nur ein Eintrag für heute ist „läuft noch“; fehlt er (vor dem ersten Lauf des Tages), ist der letzte Tag abgeschlossen
  const today = market.today?.date ?? '';
  const month = (market.today?.date ?? market.days[market.days.length - 1]?.date ?? '').slice(0, 7);
  const showYear = market.months.length >= 2;
  const active: Mode = showYear ? mode : 'month';
  const rows = active === 'month' ? market.days.map((day) => dayRow(day, today)) : market.months.map((item) => monthRow(item, month));
  const total = rows.reduce((sum, row) => sum + row.valueEur, 0);
  const label =
    active === 'month'
      ? `Marktwert pro Tag im ${month ? monthName(month) : 'laufenden Monat'}, bisher ${formatEuro(total)}.`
      : `Marktwert pro Monat in den letzten zwölf Monaten, zusammen ${formatEuro(total)}.`;
  const fill = (row: Row): string => (row.state === 'running' ? colors.sun : row.state === 'incomplete' ? 'url(#market-hatch)' : colors.bar);

  if (market.today === null && market.days.length === 0) {
    return (
      <section aria-labelledby="market-heading" className="card">
        <h2 id="market-heading" className="text-h2 font-semibold">
          Sonnenstrom am Strommarkt
        </h2>
        <p role="status" className="mt-4 text-sm text-muted">
          Noch keine Marktdaten. Die erste Berechnung folgt mit dem nächsten Datenabruf.
        </p>
      </section>
    );
  }

  return (
    <section aria-labelledby="market-heading" className="card">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="market-heading" className="text-h2 font-semibold">
          Sonnenstrom am Strommarkt
        </h2>
        {showYear ? (
          <div role="group" aria-label="Zeitraum" className="flex w-full gap-1 rounded-full bg-track p-1 sm:w-auto">
            {(['month', 'year'] as const).map((item) => (
              <button
                key={item}
                type="button"
                aria-pressed={active === item}
                onClick={() => setModeParam(item === 'year' ? 'jahr' : null)}
                className={`min-h-11 flex-auto rounded-full px-3 py-1 text-sm leading-tight font-semibold sm:flex-none sm:px-4 ${active === item ? 'bg-btn text-btn-text' : 'text-muted hover:text-text'}`}
              >
                {item === 'month' ? 'Monat' : 'Jahr'}
              </button>
            ))}
          </div>
        ) : null}
      </div>
      <p className="mt-1 text-sm text-muted">Was der Solarstrom aus Schwabmünchen am Day-Ahead-Markt der Strombörse wert ist.</p>

      <Figures today={market.today} />

      <div role="img" aria-label={label} className="mt-6 h-56 w-full">
        <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 560, height: 224 }}>
          <BarChart data={rows} margin={{ top: 8, right: 0, bottom: 0, left: -8 }} barCategoryGap={2}>
            <defs>
              <pattern id="market-hatch" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                <rect width="6" height="6" fill={colors.bar} opacity={0.35} />
                <line x1="0" y1="0" x2="0" y2="6" stroke={colors.bar} strokeWidth="3" />
              </pattern>
            </defs>
            <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
            <XAxis dataKey="label" tick={{ fill: colors.muted, fontSize: 12 }} axisLine={false} tickLine={false} interval="preserveStartEnd" />
            <YAxis tick={{ fill: colors.muted, fontSize: 12 }} tickFormatter={(value: number) => formatNumber(value)} axisLine={false} tickLine={false} width={60} />
            <Tooltip
              cursor={{ fill: colors.line, opacity: 0.4 }}
              formatter={(value, _name, item) => {
                const row = item.payload as Row;
                return [`${formatEuro(Number(value))}, ${formatEnergy(row.energyKwh)}, Ø ${centsPerKwh(row)}`, 'Marktwert'];
              }}
              labelFormatter={(_label, payload) => (payload[0]?.payload as Row | undefined)?.tableLabel ?? ''}
              contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
              // Balken färben sich per Cell, ohne itemStyle nimmt Recharts für die Zeile Schwarz (im Dunkelmodus unlesbar)
              itemStyle={{ color: colors.text }}
              separator=": "
            />
            <Bar dataKey="valueEur" isAnimationActive={false} name="Marktwert">
              {rows.map((row) => (
                <Cell key={row.key} fill={fill(row)} />
              ))}
            </Bar>
          </BarChart>
        </ResponsiveContainer>
      </div>
      <p className="mt-3 text-sm text-muted">
        Euro pro {active === 'month' ? 'Tag' : 'Monat'}. Hellgrün: läuft noch. Schraffiert: Börsenpreise fehlen teilweise.
      </p>
      <ChartTable
        caption={active === 'month' ? 'Marktwert pro Tag' : 'Marktwert pro Monat'}
        head={[active === 'month' ? 'Tag' : 'Monat', 'Marktwert', 'Erzeugung', 'Durchschnittserlös', 'Negative Preise']}
        rows={rows.map((row) => [row.tableLabel, formatEuro(row.valueEur), formatEnergy(row.energyKwh), centsPerKwh(row), formatDuration(row.negativeHours)])}
      />

      <details className="mt-4 text-sm">
        <summary className="inline-flex min-h-11 cursor-pointer items-center underline">Was bedeuten negative Strompreise?</summary>
        <p className="mt-2 max-w-prose">
          An sonnigen und windigen Tagen wird um die Mittagszeit oft mehr Strom erzeugt, als gerade gebraucht wird. Dann
          fällt der Börsenpreis, manchmal unter null: Wer Strom abnimmt, bekommt Geld dafür. Speicher, E-Autos und
          Wärmepumpen, die genau dann laden, glätten diese Spitze. Viele Anlagenbetreiber erhalten je nach Anlage
          trotzdem ihre EEG-Vergütung, deshalb ist der Marktwert hier nicht ihr Einkommen.
        </p>
      </details>
      <p className="mt-4 text-xs text-muted">
        Schätzung: erzeugte Energie × Day-Ahead-Börsenpreis. Nicht die tatsächliche Vergütung der Anlagenbetreiber.
      </p>
      <a className="mt-3 inline-flex min-h-11 items-center font-semibold underline" href="/netz">
        Mehr zum Stromnetz: Frequenz, Strommix und Preise
      </a>
    </section>
  );
}
