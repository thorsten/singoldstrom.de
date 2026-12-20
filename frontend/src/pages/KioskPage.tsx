import { type ReactElement, useEffect, useMemo, useState } from 'react';
import type { BestTimes, CityMix, Generation, GridMix, Summary } from '../api/types';
import { KioskFooter } from '../components/kiosk/KioskFooter';
import { BEST_TIME_TITLE, BestTimeSlide, hasBestTime } from '../components/kiosk/slides/BestTimeSlide';
import { BUILDOUT_TITLE, BuildoutSlide } from '../components/kiosk/slides/BuildoutSlide';
import { CURVE_TITLE, CurveSlide } from '../components/kiosk/slides/CurveSlide';
import { GRID_TITLE, GridSlide } from '../components/kiosk/slides/GridSlide';
import { MIX_TITLE, MixSlide } from '../components/kiosk/slides/MixSlide';
import { NOW_TITLE, NowSlide } from '../components/kiosk/slides/NowSlide';
import { useDailyReload } from '../components/kiosk/useDailyReload';
import { useRotation } from '../components/kiosk/useRotation';
import { useWakeLock } from '../components/kiosk/useWakeLock';
import { useApi } from '../hooks/useApi';
import { useBareTheme } from '../lib/bareTheme';
import { parseKioskParams, type SlideKey } from '../lib/kioskParams';

/** Alle 5 Minuten neu laden; schlägt das fehl, bleiben die letzten Werte stehen */
const POLL_MS = 5 * 60 * 1000;
const NEW_VERSION_HOUR = 4;
const HIDE_POINTER_MS = 5000;

/** Holt einmal am Tag den neuen Stand der Anwendung */
const fetchNewVersion = (): void => window.location.reload();

const isFullscreen = (): boolean => (document.fullscreenElement ?? null) !== null;

/** true nach 5 Sekunden ohne Mausbewegung */
function useIdlePointer(): boolean {
  const [idle, setIdle] = useState(false);
  useEffect(() => {
    let timer = window.setTimeout(() => setIdle(true), HIDE_POINTER_MS);
    const onMove = (): void => {
      setIdle(false);
      window.clearTimeout(timer);
      timer = window.setTimeout(() => setIdle(true), HIDE_POINTER_MS);
    };
    window.addEventListener('mousemove', onMove);
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener('mousemove', onMove);
    };
  }, []);
  return idle;
}

/** Browser erlauben Vollbild nur nach einer Eingabe: Knopf, solange Vollbild möglich und nicht an ist */
function FullscreenButton() {
  const [active, setActive] = useState(isFullscreen);
  useEffect(() => {
    const onChange = (): void => setActive(isFullscreen());
    document.addEventListener('fullscreenchange', onChange);
    return () => document.removeEventListener('fullscreenchange', onChange);
  }, []);
  if (active || typeof document.documentElement.requestFullscreen !== 'function') {
    return null;
  }
  return (
    <button
      type="button"
      onClick={() => void document.documentElement.requestFullscreen().catch(() => undefined)}
      className="kiosk-text absolute right-[2vmin] top-[2vmin] rounded-full border border-line bg-surface px-[1em] py-[0.3em] font-semibold"
    >
      Vollbild
    </button>
  );
}

/**
 * Vollbildansicht für einen Bildschirm ohne Bedienung: wechselt die Ansichten, lädt nur, was eine gewählte Ansicht
 * braucht, überspringt Ansichten ohne Daten, hält den Bildschirm wach und holt einmal am Tag den neuen Stand.
 */
export function KioskPage() {
  useBareTheme();
  useWakeLock();
  useDailyReload(NEW_VERSION_HOUR, fetchNewVersion);
  const idle = useIdlePointer();
  const { seconds, slides: wanted } = useMemo(() => parseKioskParams(window.location.search), []);
  const needs = (...keys: SlideKey[]): { enabled: boolean } => ({ enabled: keys.some((key) => wanted.includes(key)) });

  const summary = useApi<Summary>('/api/summary', POLL_MS, needs('jetzt', 'ausbau'));
  const generation = useApi<Generation>('/api/generation', POLL_MS, needs('kurve'));
  const cityMix = useApi<CityMix>('/api/mix', POLL_MS, needs('mix'));
  const bestTimes = useApi<BestTimes>('/api/best-times', POLL_MS, needs('zeit'));
  const gridMix = useApi<GridMix>('/api/grid/mix', POLL_MS, needs('netz'));

  const render: Record<SlideKey, () => { title: string; element: ReactElement } | null> = {
    jetzt: () =>
      summary.status === 'ok' && summary.data.live.timestamp !== null
        ? { title: NOW_TITLE, element: <NowSlide summary={summary.data} /> }
        : null,
    kurve: () =>
      generation.status === 'ok' && generation.data.points.length > 0
        ? { title: CURVE_TITLE, element: <CurveSlide generation={generation.data} /> }
        : null,
    ausbau: () =>
      summary.status === 'ok' && summary.data.pv.unitCount > 0
        ? { title: BUILDOUT_TITLE, element: <BuildoutSlide summary={summary.data} /> }
        : null,
    mix: () =>
      cityMix.status === 'ok' && cityMix.data.groups.length > 0 ? { title: MIX_TITLE, element: <MixSlide mix={cityMix.data} /> } : null,
    zeit: () =>
      bestTimes.status === 'ok' && hasBestTime(bestTimes.data, new Date())
        ? { title: BEST_TIME_TITLE, element: <BestTimeSlide bestTimes={bestTimes.data} /> }
        : null,
    netz: () =>
      gridMix.status === 'ok' && gridMix.data.timestamp !== null ? { title: GRID_TITLE, element: <GridSlide mix={gridMix.data} /> } : null,
  };
  const available = wanted.flatMap((key) => {
    const slide = render[key]();
    return slide ? [{ key, ...slide }] : [];
  });
  const rotation = useRotation(available.length, seconds);
  const current = available[rotation.index];

  return (
    <main
      data-testid="kiosk"
      className={`relative flex h-dvh w-full flex-col gap-[3vmin] overflow-hidden bg-surface p-[4vmin] text-text ${idle ? 'cursor-none' : ''}`}
    >
      <FullscreenButton />
      {current ? (
        <div key={current.key} className="flex min-h-0 flex-1 flex-col">
          {current.element}
        </div>
      ) : (
        <p role="status" className="kiosk-title flex flex-1 items-center justify-center text-muted">
          Daten werden geladen …
        </p>
      )}
      <KioskFooter
        labels={available.map((slide) => slide.title)}
        active={rotation.index}
        paused={rotation.paused}
        dataFrom={summary.status === 'ok' ? summary.data.live.timestamp : null}
      />
    </main>
  );
}
