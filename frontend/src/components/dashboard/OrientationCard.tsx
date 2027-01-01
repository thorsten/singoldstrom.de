import { CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { OrientationData, OrientationGroupKey } from '../../api/types';
import { StackedBar } from '../charts/StackedBar';
import { useThemeColors } from '../../hooks/useThemeColors';
import { formatDuration, formatNumber, formatPeak, formatPercent } from '../../lib/format';
import { ChartTable } from './ChartTable';

const GROUPS: Record<OrientationGroupKey, { label: string; color: string }> = {
  south: { label: 'Süd', color: 'var(--sg-sun)' },
  southEastWest: { label: 'Südost, Südwest', color: 'var(--sg-teal)' },
  eastWest: { label: 'Ost, West', color: 'var(--sg-normal)' },
  other: { label: 'Nord, nachgeführt', color: 'var(--sg-bar)' },
  unknown: { label: 'ohne Angabe', color: 'var(--sg-muted)' },
};

/** „21. Juni“ aus YYYY-MM-DD */
function dayAndMonth(date: string): string {
  return new Intl.DateTimeFormat('de-DE', { day: 'numeric', month: 'long', timeZone: 'UTC' }).format(new Date(`${date}T00:00:00Z`));
}

/** „8 % niedriger“, „3 % höher“, „gleich hoch“ für ein Verhältnis zur Südausrichtung */
export function comparedToSouth(ratio: number): string {
  const percent = Math.round((ratio - 1) * 100);
  if (percent === 0) {
    return 'gleich hoch';
  }
  return `${formatNumber(Math.abs(percent))} % ${percent < 0 ? 'niedriger' : 'höher'}`;
}

/** Leistung nach Hauptausrichtung und was die Mischung mit der Tageskurve macht */
export function OrientationCard({ data }: { data: OrientationData }) {
  const colors = useThemeColors();
  if (data.totalKwp <= 0) {
    return null;
  }
  const profile = data.profile;
  const day = profile ? dayAndMonth(profile.date) : '';

  return (
    <section aria-labelledby="orientation-heading" className="card flex flex-col">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="orientation-heading" className="text-h2 font-semibold">
          Ausrichtung der Anlagen
        </h2>
        <a className="text-sm text-muted underline" href="/methodik#ausrichtung">
          So rechnen wir
        </a>
      </div>
      <p className="mt-1 mb-4 text-sm text-muted">Installierte Leistung nach Hauptausrichtung laut Marktstammdatenregister.</p>
      <StackedBar
        label="Installierte Leistung nach Ausrichtung"
        segments={data.groups.map((group) => ({
          key: group.key,
          label: GROUPS[group.key].label,
          value: group.kwp,
          color: GROUPS[group.key].color,
          detail: formatPeak(group.kwp),
        }))}
      />
      {profile ? (
        <>
          <p className="mt-4 text-sm" data-testid="orientation-profile">
            Nicht jedes Dach zeigt nach Süden, und das verbreitert die Tageskurve: An einem wolkenlosen {day} liefern die Anlagen{' '}
            {formatDuration(profile.fleet.halfPeakHours)} lang mindestens die Hälfte ihrer Spitzenleistung. Wären alle nach Süden
            ausgerichtet, wären es {formatDuration(profile.south.halfPeakHours)}. Die Mittagsspitze ist {comparedToSouth(profile.fleet.peak)},
            der Tagesertrag {comparedToSouth(profile.energyRatio)}.
          </p>
          <div
            role="img"
            aria-label={`Tageskurve an einem wolkenlosen ${day}: tatsächliche Mischung der Ausrichtungen gegen reine Südausrichtung, bezogen auf die Spitze der Südausrichtung.`}
            className="mt-4 h-48 w-full"
          >
            <ResponsiveContainer width="100%" height="100%" initialDimension={{ width: 480, height: 192 }}>
              <LineChart data={profile.points} margin={{ top: 8, right: 8, bottom: 0, left: -8 }}>
                <CartesianGrid vertical={false} stroke={colors.line} strokeDasharray="2 4" />
                <XAxis
                  dataKey="time"
                  tick={{ fill: colors.muted, fontSize: 12 }}
                  axisLine={false}
                  tickLine={false}
                  ticks={profile.points.filter((point) => /^(06|09|12|15|18|21):00$/.test(point.time)).map((point) => point.time)}
                />
                <YAxis
                  tick={{ fill: colors.muted, fontSize: 12 }}
                  tickFormatter={(value: number) => formatPercent(value)}
                  axisLine={false}
                  tickLine={false}
                  width={52}
                />
                <Tooltip
                  formatter={(value, name) => [formatPercent(Number(value)), name === 'fleet' ? 'Tatsächliche Mischung' : 'Alles nach Süden']}
                  labelFormatter={(label) => `${String(label)} Uhr`}
                  contentStyle={{ background: colors.surface, borderColor: colors.line, borderRadius: 14, color: colors.text }}
                  itemStyle={{ color: colors.text }}
                  separator=": "
                />
                <Line dataKey="south" stroke={colors.muted} strokeWidth={2} strokeDasharray="5 4" dot={false} isAnimationActive={false} />
                <Line dataKey="fleet" stroke={colors.normal} strokeWidth={2.5} dot={false} isAnimationActive={false} />
              </LineChart>
            </ResponsiveContainer>
          </div>
          <ul className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm">
            <li className="flex items-center gap-2">
              <span aria-hidden="true" className="inline-block h-0.5 w-5" style={{ background: colors.normal }} />
              Tatsächliche Mischung
            </li>
            <li className="flex items-center gap-2">
              <span aria-hidden="true" className="inline-block w-5 border-t-2 border-dashed" style={{ borderColor: colors.muted }} />
              Alles nach Süden ({profile.southTilt}° Neigung)
            </li>
          </ul>
          <p className="mt-3 text-sm text-muted">
            Die Kurven stammen aus einem vereinfachten Modell für wolkenlosen Himmel, ohne Verschattung; 100 % ist die Spitze der
            reinen Südausrichtung. Ost-West-Anlagen zählen je zur Hälfte nach Osten und nach Westen, Anlagen ohne Angabe als Süd.
          </p>
          <ChartTable
            caption={`Tageskurve an einem wolkenlosen ${day}, Anteil an der Spitze der Südausrichtung`}
            head={['Uhrzeit', 'Tatsächliche Mischung', 'Alles nach Süden']}
            rows={profile.points
              .filter((point) => point.time.endsWith(':00'))
              .map((point) => [point.time, formatPercent(point.fleet), formatPercent(point.south)])}
          />
        </>
      ) : null}
    </section>
  );
}
