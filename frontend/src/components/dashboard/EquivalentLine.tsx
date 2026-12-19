import { useEffect, useState } from 'react';

function prefersReducedMotion(): boolean {
  return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/** Rotierender Satz unter der Live-Zahl; bei reduzierter Bewegung kein automatischer Wechsel */
export function EquivalentLine({ sentences, intervalMs = 8000 }: { sentences: string[]; intervalMs?: number }) {
  const [index, setIndex] = useState(0);
  const count = sentences.length;

  useEffect(() => {
    if (count < 2 || prefersReducedMotion()) {
      return undefined;
    }
    const timer = window.setInterval(() => setIndex((current) => (current + 1) % count), intervalMs);
    return () => window.clearInterval(timer);
  }, [count, intervalMs]);

  if (count === 0) {
    return null;
  }

  return (
    <p className="mt-3 text-hero-muted" aria-live="off" data-testid="equivalent">
      {sentences[index % count]}
    </p>
  );
}
