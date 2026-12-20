import { useState } from 'react';

type CopyState = 'idle' | 'copied' | 'manual';

/** Kopiert einen Text in die Zwischenablage; ohne Zwischenablage (alter Browser, kein HTTPS) bittet er um Handarbeit */
export function CopyButton({ text, label = 'Kopieren' }: { text: string; label?: string }) {
  const [state, setState] = useState<CopyState>('idle');

  const copy = async (): Promise<void> => {
    const clipboard = typeof navigator === 'undefined' ? undefined : (navigator.clipboard as Clipboard | undefined);
    if (!clipboard) {
      setState('manual');
      return;
    }
    try {
      await clipboard.writeText(text);
      setState('copied');
    } catch {
      setState('manual');
    }
  };

  return (
    <span className="inline-flex flex-wrap items-center gap-3">
      <button type="button" onClick={() => void copy()} className="min-h-11 rounded-full border border-line px-4 text-sm font-semibold">
        {label}
      </button>
      {state === 'idle' ? null : (
        <span role="status" className="text-sm text-muted">
          {state === 'copied' ? 'Kopiert.' : 'Bitte den Text markieren und von Hand kopieren.'}
        </span>
      )}
    </span>
  );
}
