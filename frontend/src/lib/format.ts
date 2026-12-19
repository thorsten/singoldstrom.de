const nf = (digits: number): Intl.NumberFormat =>
  new Intl.NumberFormat('de-DE', { minimumFractionDigits: digits, maximumFractionDigits: digits });

export function formatNumber(value: number, digits = 0): string {
  return nf(digits).format(value);
}

/** Leistung: „3.412 kW“, ab 10.000 kW als „12,3 MW“ */
export function formatPower(kw: number): string {
  return kw >= 10_000 ? `${formatNumber(kw / 1000, 1)} MW` : `${formatNumber(kw)} kW`;
}

/** Installierte Leistung: „780 kWp“, ab 1.000 kWp als „25,1 MWp“ */
export function formatPeak(kwp: number): string {
  return kwp >= 1000 ? `${formatNumber(kwp / 1000, 1)} MWp` : `${formatNumber(kwp)} kWp`;
}

/** Energie: „812 kWh“, ab 1.000 kWh als „12,4 MWh“ */
export function formatEnergy(kwh: number): string {
  return kwh >= 1000 ? `${formatNumber(kwh / 1000, 1)} MWh` : `${formatNumber(kwh)} kWh`;
}

export function formatPercent(share: number): string {
  return `${formatNumber(share * 100, share < 0.1 ? 1 : 0)} %`;
}

/** „12:15“ aus einem ISO-String mit Offset (lokale Zeit kommt fertig aus der API) */
export function clockTime(iso: string): string {
  return iso.slice(11, 16);
}

export function formatDateTime(iso: string): string {
  const date = new Date(iso);
  return new Intl.DateTimeFormat('de-DE', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'Europe/Berlin',
  }).format(date);
}

export function formatDate(iso: string): string {
  return new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'Europe/Berlin' }).format(
    new Date(iso),
  );
}

/** Euro ohne Nachkommastellen: „12.346 €“ */
export function formatEuro(value: number): string {
  return `${formatNumber(value)} €`;
}

/** Dauer aus Viertelstunden: „4 Stunden“, „1 Stunde 15 Minuten“, „45 Minuten“ */
export function formatDuration(hours: number): string {
  const whole = Math.floor(hours);
  const minutes = Math.round((hours - whole) * 60);
  const hourText = `${whole} ${whole === 1 ? 'Stunde' : 'Stunden'}`;
  if (minutes === 0) {
    return hourText;
  }
  return whole === 0 ? `${minutes} Minuten` : `${hourText} ${minutes} Minuten`;
}
