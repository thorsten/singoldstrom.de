import type { ReactNode } from 'react';

/**
 * Visuell versteckte Tabellen-Alternative zu einem Chart (Screenreader).
 * Das sr-only liegt auf dem Wrapper: Tabellen ignorieren width: 1px und würden die Seite sonst mobil verbreitern.
 */
export function ChartTable({ caption, head, rows }: { caption: string; head: string[]; rows: ReactNode[][] }) {
  return (
    <div className="sr-only">
      <table>
        <caption>{caption}</caption>
        <thead>
          <tr>
            {head.map((cell) => (
              <th key={cell} scope="col">
                {cell}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row, index) => (
            <tr key={index}>
              {row.map((cell, cellIndex) => (
                <td key={cellIndex}>{cell}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
