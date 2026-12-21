import type { GridFrequency } from '../../api/types';
import { formatNumber } from '../../lib/format';

type Scale = GridFrequency['scale'];

const NOMINAL_HZ = 50;
const RADIUS = 80;
const CENTER = { x: 100, y: 100 };

/** Winkel der Nadel in Grad: −90 am linken Ende der Skala, 0 in der Mitte, +90 am rechten Ende */
export function needleAngle(hz: number, scale: Scale): number {
  const clamped = Math.min(scale.maxHz, Math.max(scale.minHz, hz));
  return ((clamped - scale.minHz) / (scale.maxHz - scale.minHz)) * 180 - 90;
}

function point(angle: number, radius: number): { x: number; y: number } {
  const radians = ((angle - 90) * Math.PI) / 180;
  return { x: CENTER.x + radius * Math.cos(radians), y: CENTER.y + radius * Math.sin(radians) };
}

function arc(from: number, to: number): string {
  const start = point(from, RADIUS);
  const end = point(to, RADIUS);
  return `M ${start.x.toFixed(2)} ${start.y.toFixed(2)} A ${RADIUS} ${RADIUS} 0 0 1 ${end.x.toFixed(2)} ${end.y.toFixed(2)}`;
}

function spoken(hz: number, deviationMhz: number): string {
  const value = `Netzfrequenz ${formatNumber(hz, 3)} Hertz`;
  if (deviationMhz === 0) {
    return `${value}, genau auf dem Sollwert`;
  }
  return `${value}, ${formatNumber(Math.abs(deviationMhz))} Millihertz ${deviationMhz > 0 ? 'über' : 'unter'} dem Sollwert`;
}

/** Halbkreis-Tacho um 50 Hz: grauer Bogen für die Skala, kräftiger Bogen für den Normalbereich, Nadel für den Messwert */
export function FrequencyGauge({ hz, deviationMhz, scale }: { hz: number; deviationMhz: number; scale: Scale }) {
  const normal = scale.normalMhz / 1000;
  const tip = point(needleAngle(hz, scale), RADIUS - 14);

  return (
    <svg viewBox="0 0 200 122" role="img" aria-label={spoken(hz, deviationMhz)} className="mx-auto w-full max-w-xs">
      <path d={arc(-90, 90)} fill="none" stroke="var(--sg-track)" strokeWidth="14" strokeLinecap="round" />
      <path
        d={arc(needleAngle(NOMINAL_HZ - normal, scale), needleAngle(NOMINAL_HZ + normal, scale))}
        fill="none"
        stroke="var(--sg-teal)"
        strokeWidth="14"
      />
      <line x1={CENTER.x} y1={CENTER.y} x2={tip.x.toFixed(2)} y2={tip.y.toFixed(2)} stroke="var(--sg-text)" strokeWidth="3" strokeLinecap="round" />
      <circle cx={CENTER.x} cy={CENTER.y} r="6" fill="var(--sg-text)" />
      <text x="20" y="119" textAnchor="middle" fontSize="10" fill="var(--sg-muted)">
        {formatNumber(scale.minHz, 1)}
      </text>
      <text x="100" y="12" textAnchor="middle" fontSize="10" fill="var(--sg-muted)">
        {formatNumber(NOMINAL_HZ, 1)}
      </text>
      <text x="180" y="119" textAnchor="middle" fontSize="10" fill="var(--sg-muted)">
        {formatNumber(scale.maxHz, 1)}
      </text>
    </svg>
  );
}

/** Leerer Tacho in derselben Größe, solange der Messwert lädt */
export function FrequencyGaugeSkeleton() {
  return (
    <svg viewBox="0 0 200 122" aria-hidden="true" className="mx-auto w-full max-w-xs">
      <path d={arc(-90, 90)} fill="none" stroke="var(--sg-track)" strokeWidth="14" strokeLinecap="round" />
    </svg>
  );
}
