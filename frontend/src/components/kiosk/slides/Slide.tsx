import type { ReactNode } from 'react';

/** Rahmen einer Kiosk-Ansicht: Überschrift oben, Inhalt füllt den Rest */
export function Slide({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="kiosk-fade flex min-h-0 flex-1 flex-col">
      <h1 className="kiosk-title font-display font-semibold">{title}</h1>
      <div className="flex min-h-0 flex-1 flex-col justify-center">{children}</div>
    </section>
  );
}

/** Kennzahl mit Beschriftung */
export function Figure({ label, value, detail }: { label: string; value: string; detail?: string }) {
  return (
    <div>
      <dt className="kiosk-text text-muted">{label}</dt>
      <dd className="kiosk-value font-display font-semibold tabular-nums">{value}</dd>
      {detail ? <dd className="kiosk-text text-muted">{detail}</dd> : null}
    </div>
  );
}
