import { lazy, Suspense } from 'react';
import type { Generation } from '../../../api/types';
import { Slide } from './Slide';

// Recharts ist groß: erst laden, wenn die Ansicht dran ist
const DayChart = lazy(() => import('../../dashboard/DayChart').then((module) => ({ default: module.DayChart })));

export const CURVE_TITLE = 'Sonnenstrom heute';

export function CurveSlide({ generation }: { generation: Generation }) {
  return (
    <Slide title={CURVE_TITLE}>
      {/* Kein zoom: Recharts misst seine Breite selbst und liefe sonst rechts aus dem Bild */}
      <div className="kiosk-chart">
        <Suspense fallback={null}>
          <DayChart generation={generation} />
        </Suspense>
      </div>
    </Slide>
  );
}
