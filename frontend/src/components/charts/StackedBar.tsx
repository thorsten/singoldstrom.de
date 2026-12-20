import { formatPercent } from '../../lib/format';

export interface StackedBarSegment {
  key: string;
  label: string;
  value: number;
  /** CSS-Farbe, z. B. var(--sg-mix-solar) */
  color: string;
  /** Zusatz in der Legende, z. B. „25 MW“ */
  detail?: string;
}

/**
 * Ein Ganzes in Teilen: waagerechter Balken mit Legende. Die Legende trägt Namen und Anteile, damit nichts allein an
 * der Farbe hängt; Teile mit 0 stehen nur in der Legende.
 */
export function StackedBar({ segments, label }: { segments: StackedBarSegment[]; label: string }) {
  const total = segments.reduce((sum, segment) => sum + segment.value, 0);
  const share = (segment: StackedBarSegment): number => (total > 0 ? segment.value / total : 0);

  return (
    <div>
      <div
        role="img"
        aria-label={`${label}: ${segments.map((segment) => `${segment.label} ${formatPercent(share(segment))}`).join(', ')}`}
        className="flex h-7 w-full gap-0.5 overflow-hidden rounded-md"
      >
        {segments
          .filter((segment) => segment.value > 0)
          .map((segment) => (
            <div
              key={segment.key}
              data-segment={segment.key}
              title={`${segment.label}: ${formatPercent(share(segment))}`}
              className="h-full min-w-0.5"
              style={{ flexGrow: segment.value, flexBasis: 0, background: segment.color }}
            />
          ))}
      </div>
      <ul className="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-3">
        {segments.map((segment) => (
          <li key={segment.key} className="flex items-baseline gap-2">
            <span aria-hidden="true" className="inline-block h-2.5 w-2.5 shrink-0 rounded-sm" style={{ background: segment.color }} />
            <span className="min-w-0">
              <span>{segment.label}</span>
              <span className="ml-1.5 font-semibold tabular-nums">{formatPercent(share(segment))}</span>
              {segment.detail ? <span className="ml-1.5 text-muted tabular-nums">{segment.detail}</span> : null}
            </span>
          </li>
        ))}
      </ul>
    </div>
  );
}
