import type { Summary } from '../../api/types';
import { formatEnergy, formatNumber, formatPeak } from '../../lib/format';

export interface Kpi {
  label: string;
  value: string;
  /** Zubau oder Einordnung unter dem Wert; entfällt, wenn es nichts zu sagen gibt */
  delta?: string;
}

/** Beschriftungen der Kennzahlen auf der Startseite, auch für die Platzhalter, solange die Daten laden */
export const SUMMARY_KPI_LABELS = ['Installierte PV-Leistung', 'Solaranlagen', 'Batteriespeicher', 'Öffentliche Ladepunkte'] as const;

export function summaryKpis(summary: Summary): Kpi[] {
  const { pv, storage, charging, year } = summary;
  return [
    { label: SUMMARY_KPI_LABELS[0], value: formatPeak(pv.installedKwp), delta: `+${formatPeak(pv.addedKwpThisYear)} in ${year}` },
    { label: SUMMARY_KPI_LABELS[1], value: formatNumber(pv.unitCount), delta: `+${formatNumber(pv.addedUnitsThisYear)} in ${year}` },
    { label: SUMMARY_KPI_LABELS[2], value: formatEnergy(storage.capacityKwh), delta: `+${formatEnergy(storage.addedKwhThisYear)} in ${year}` },
    {
      label: SUMMARY_KPI_LABELS[3],
      value: formatNumber(charging.chargePointCount),
      delta: `+${formatNumber(charging.addedChargePointsThisYear)} in ${year}, davon ${formatNumber(charging.fastChargePointCount)} schnell`,
    },
  ];
}

/**
 * Kacheln in Endgröße, solange die Daten laden: Die Reihe steht sofort und schiebt beim Eintreffen der Zahlen
 * nichts nach unten (Layout-Verschiebung). withoutDelta: Beschriftungen der Kacheln, die auch mit Daten keine zweite Zeile haben.
 */
export function placeholderKpis(labels: readonly string[], withoutDelta: readonly string[] = []): Kpi[] {
  return labels.map((label) => (withoutDelta.includes(label) ? { label, value: '–' } : { label, value: '–', delta: '\u00a0' }));
}

/** KPI-Reihe; überlappt die dunkle Kopfzone um 40 px (DESIGN.md) */
export function KpiRow({ kpis }: { kpis: Kpi[] }) {
  return (
    <section aria-label="Kennzahlen" className="container-page relative z-10 -mt-10">
      <dl className="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-4">
        {kpis.map((kpi) => (
          <div key={kpi.label} className="card !p-6">
            <dt className="text-sm font-semibold text-muted">{kpi.label}</dt>
            <dd className="mt-1 font-display text-kpi font-semibold leading-tight tabular-nums">{kpi.value}</dd>
            {kpi.delta === undefined ? null : <dd className="mt-1 text-sm font-semibold text-delta tabular-nums">{kpi.delta}</dd>}
          </div>
        ))}
      </dl>
    </section>
  );
}
