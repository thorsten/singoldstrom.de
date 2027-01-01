import type { Meta } from '../../api/types';
import { useApi } from '../../hooks/useApi';
import { formatDate, formatDateTime } from '../../lib/format';

/** Datenstand im Footer */
export function DataStatus() {
  const meta = useApi<Meta>('/api/meta');
  if (meta.status !== 'ok') {
    return null;
  }

  const { mastr, irradiance } = meta.data.imports;
  const parts = [
    mastr.lastSuccessAt ? `Anlagen ${formatDate(mastr.lastSuccessAt)}` : null,
    irradiance.lastSuccessAt ? `Einstrahlung ${formatDateTime(irradiance.lastSuccessAt)}` : null,
  ].filter((part): part is string => part !== null);

  return parts.length > 0 ? <>Datenstand: {parts.join(' und ')}</> : null;
}
