import { useCallback, useState } from 'react';

/**
 * Filter in der Adresse (`?name=wert`): Die Ansicht lässt sich teilen und übersteht ein Neuladen. `null` entfernt den
 * Parameter. Ersetzt den Verlaufseintrag, damit „Zurück“ nicht durch jeden Filterklick läuft.
 */
export function useQueryParam(name: string): [string | null, (value: string | null) => void] {
  const [value, setValue] = useState<string | null>(() => new URLSearchParams(window.location.search).get(name));
  const update = useCallback(
    (next: string | null) => {
      const url = new URL(window.location.href);
      if (next === null) {
        url.searchParams.delete(name);
      } else {
        url.searchParams.set(name, next);
      }
      window.history.replaceState(window.history.state, '', url);
      setValue(next);
    },
    [name],
  );

  return [value, update];
}
