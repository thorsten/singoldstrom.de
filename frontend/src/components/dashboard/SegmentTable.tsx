import { useState } from 'react';
import type { SegmentRow, Segments } from '../../api/types';
import { formatNumber, formatPeak, formatPercent } from '../../lib/format';

export const USAGE_LABELS: Record<string, string> = {
  household: 'Haushalte',
  commercial: 'Gewerbe, Handel, Dienstleistung',
  industry: 'Industrie',
  agriculture: 'Landwirtschaft',
  public: 'Öffentliche Gebäude',
  other: 'Sonstige',
  unknown: 'Ohne Angabe',
};

export const LOCATION_LABELS: Record<string, string> = {
  building: 'Auf Gebäuden',
  ground: 'Freifläche',
  balcony: 'Balkonkraftwerke',
  other: 'Sonstige',
};

type SortKey = 'label' | 'kwp' | 'units';

const COLUMNS: { key: SortKey; label: string; numeric: boolean }[] = [
  { key: 'label', label: 'Bereich', numeric: false },
  { key: 'kwp', label: 'Leistung', numeric: true },
  { key: 'units', label: 'Anlagen', numeric: true },
];

/**
 * Installierte Leistung nach Nutzungsbereich (statt Ortsteilen, siehe docs/DECISIONS.md), sortierbar.
 */
export function SegmentTable({ segments }: { segments: Segments }) {
  const [sort, setSort] = useState<{ key: SortKey; descending: boolean }>({ key: 'kwp', descending: true });
  const label = (row: SegmentRow): string => USAGE_LABELS[row.key] ?? row.key;

  const rows = [...segments.usage].sort((a, b) => {
    const order = sort.key === 'label' ? label(a).localeCompare(label(b), 'de') : a[sort.key] - b[sort.key];
    return sort.descending ? -order : order;
  });
  const balcony = segments.location.find((row) => row.key === 'balcony');

  const toggle = (key: SortKey): void =>
    setSort((previous) => ({ key, descending: previous.key === key ? !previous.descending : key !== 'label' }));

  return (
    <section aria-labelledby="segments-heading" className="card">
      <h2 id="segments-heading" className="text-h2 font-semibold">
        Wer erzeugt den Strom?
      </h2>
      <p className="mt-1 text-sm text-muted">Installierte Leistung nach Nutzungsbereich laut Marktstammdatenregister.</p>
      <table className="mt-4 w-full border-collapse text-sm">
        <thead>
          <tr>
            {COLUMNS.map((column) => (
              <th
                key={column.key}
                scope="col"
                aria-sort={sort.key === column.key ? (sort.descending ? 'descending' : 'ascending') : 'none'}
                className={`pb-2 font-semibold text-muted ${column.numeric ? 'text-right' : 'text-left'} ${column.key === 'units' ? 'pl-3' : ''}`}
              >
                <button type="button" onClick={() => toggle(column.key)} className="inline-flex min-h-11 items-center gap-1 hover:text-text">
                  {column.label}
                  <span aria-hidden="true">{sort.key === column.key ? (sort.descending ? '↓' : '↑') : ''}</span>
                </button>
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.key} className="border-t border-line">
              <th scope="row" className="py-3 pr-3 text-left font-semibold">
                {label(row)}
                <div className="mt-2 h-2 rounded-full bg-track" aria-hidden="true">
                  <div className="h-2 rounded-full bg-teal" style={{ width: `${Math.max(row.share * 100, 1)}%` }} />
                </div>
              </th>
              <td className="py-3 text-right tabular-nums">
                {formatPeak(row.kwp)}
                <span className="block text-xs text-muted">{formatPercent(row.share)}</span>
              </td>
              <td className="py-3 pl-3 text-right tabular-nums">{formatNumber(row.units)}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {balcony ? (
        <p className="mt-4 text-sm text-muted">
          Darunter {formatNumber(balcony.units)} Balkonkraftwerke mit zusammen {formatPeak(balcony.kwp)}.
        </p>
      ) : null}
    </section>
  );
}
