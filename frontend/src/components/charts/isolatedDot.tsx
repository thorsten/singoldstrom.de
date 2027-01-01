import type { ReactElement } from 'react';

const SIZE = 6;

/**
 * Punkt für Linien ohne Marker: Ein Wert ohne Nachbarn ergibt keine Strecke und wäre sonst unsichtbar (etwa die erste
 * Viertelstunde des Tages). Zeichnet ein Quadrat nur dort, wo links und rechts kein Wert liegt. Mit `connectNulls`
 * verbindet die Linie über Lücken hinweg; dann ist ein Punkt nur allein, wenn die Reihe sonst keinen Wert hat.
 */
export function isolatedDot<Row>(
  rows: readonly Row[],
  value: (row: Row) => number | null | undefined,
  color: string,
  connectNulls = false,
): (props: { cx?: number | null; cy?: number | null; index?: number }) => ReactElement {
  const has = (index: number): boolean => {
    const row = rows[index];
    return row !== undefined && value(row) != null;
  };
  const count = connectNulls ? rows.filter((_row, index) => has(index)).length : 0;

  return function IsolatedDot({ cx, cy, index }) {
    const key = `isolated-${index ?? 'none'}`;
    if (index === undefined || cx == null || cy == null || !has(index)) {
      return <g key={key} />;
    }
    const alone = connectNulls ? count === 1 : !has(index - 1) && !has(index + 1);

    return alone ? <rect key={key} data-testid="isolated-dot" x={cx - SIZE / 2} y={cy - SIZE / 2} width={SIZE} height={SIZE} fill={color} /> : <g key={key} />;
  };
}
