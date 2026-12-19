import type { Meta } from '../../api/types';
import { useApi } from '../../hooks/useApi';

/** Quellenzeile für den CO₂-Faktor, nur wenn einer konfiguriert ist */
export function Co2Source() {
  const meta = useApi<Meta>('/api/meta');
  if (meta.status !== 'ok' || meta.data.co2 === null) {
    return null;
  }
  const { co2 } = meta.data;

  return (
    <li>
      CO₂-Faktor:{' '}
      {co2.url ? (
        <a className="underline hover:text-white" href={co2.url}>
          {co2.source}
        </a>
      ) : (
        co2.source
      )}{' '}
      ({co2.year})
    </li>
  );
}
