import type { Records } from '../api/types';
import { Placeholder } from '../components/dashboard/Placeholder';
import { useApi } from '../hooks/useApi';
import { clockTime, formatDate, formatDuration, formatEnergy, formatPower } from '../lib/format';

const MONTH = new Intl.DateTimeFormat('de-DE', { month: 'long', year: 'numeric', timeZone: 'UTC' });

function monthLabel(month: string): string {
  return MONTH.format(new Date(`${month}-01T00:00:00Z`));
}

export function RecordsPage() {
  const records = useApi<Records>('/api/records');

  return (
    <>
      <div className="bg-hero pb-16 pt-6 text-white">
        <div className="container-page">
          <h1 className="font-display text-4xl font-semibold sm:text-5xl">Rekorde</h1>
          <p className="mt-3 max-w-2xl text-hero-muted">
            Bestwerte des Sonnenstroms in Schwabmünchen. Alle Werte sind Schätzungen; der heutige Tag zählt vorläufig mit.
          </p>
        </div>
      </div>
      <div className="container-page -mt-10 space-y-8">
        {records.status === 'ok' ? (
          <RecordsContent records={records.data} />
        ) : records.status === 'error' ? (
          <p role="alert" className="card">
            Die Rekorde konnten nicht geladen werden.
          </p>
        ) : (
          <Placeholder state="loading" label="Rekorde" />
        )}
      </div>
    </>
  );
}

function RecordsContent({ records }: { records: Records }) {
  if (records.bestDay === null) {
    return <p className="card">Noch keine Daten. Die Rekorde erscheinen, sobald die ersten Tageswerte berechnet sind.</p>;
  }

  return (
    <>
      <dl className="grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-3">
        <RecordCard
          label="Ertragsreichster Tag"
          value={formatEnergy(records.bestDay.energyKwh)}
          note={`${formatDate(records.bestDay.day)}${records.bestDay.corrected ? ', satellitenkorrigiert' : ''}`}
        />
        {records.peak ? (
          <RecordCard label="Höchste Leistung" value={formatPower(records.peak.kw)} note={`${formatDate(records.peak.day)}, ${clockTime(records.peak.at)} Uhr`} />
        ) : null}
        {records.longestGreen ? (
          <RecordCard
            label="Längste grüne Phase"
            value={formatDuration(records.longestGreen.minutes / 60)}
            note={`${formatDate(records.longestGreen.day)}, ${clockTime(records.longestGreen.from)}–${clockTime(records.longestGreen.to)} Uhr`}
          />
        ) : null}
      </dl>
      <p className="text-sm text-muted">
        „Grün“ heißt: Die geschätzte Solarleistung deckt den geschätzten Strombedarf der ganzen Stadt.{' '}
        <a href="/methodik#rekorde" className="underline">
          So rechnen wir
        </a>
      </p>

      {records.co2 ? (
        <p className="card" data-testid="co2-year">
          Dieses Jahr rund <strong>{formatTonnes(records.co2.yearTonnes)}</strong> CO₂ vermieden (geschätzt).
        </p>
      ) : null}

      <section className="card" aria-labelledby="milestones-heading">
        <h2 id="milestones-heading" className="text-h2 font-semibold">
          Meilensteine
        </h2>
        <ul aria-label="Meilensteine" className="mt-3 space-y-1">
          {records.milestones.map((milestone) => (
            <li key={milestone.mwh}>
              Erster Tag über {milestone.mwh} MWh: {milestone.firstDay ? formatDate(milestone.firstDay) : 'noch nicht erreicht'}
            </li>
          ))}
        </ul>
      </section>

      <div className="grid grid-cols-[minmax(0,1fr)] gap-8 lg:grid-cols-2 lg:items-start">
        <section className="card overflow-x-auto" aria-labelledby="months-heading">
          <h2 id="months-heading" className="text-h2 font-semibold">
            Bester Tag je Monat
          </h2>
          <table aria-label="Bester Tag je Monat" className="mt-3 w-full text-left tabular-nums">
            <thead>
              <tr>
                <th scope="col">Monat</th>
                <th scope="col">Tag</th>
                <th scope="col" className="text-right">
                  Ertrag
                </th>
              </tr>
            </thead>
            <tbody>
              {records.months.map((month) => (
                <tr key={month.month}>
                  <td>{monthLabel(month.month)}</td>
                  <td>{formatDate(month.bestDay)}</td>
                  <td className="text-right">{formatEnergy(month.energyKwh)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        <section className="card overflow-x-auto" aria-labelledby="years-heading">
          <h2 id="years-heading" className="text-h2 font-semibold">
            Jahre
          </h2>
          <table aria-label="Jahre" className="mt-3 w-full text-left tabular-nums">
            <thead>
              <tr>
                <th scope="col">Jahr</th>
                <th scope="col">Bester Tag</th>
                <th scope="col" className="text-right">
                  Summe
                </th>
              </tr>
            </thead>
            <tbody>
              {records.years.map((year) => (
                <tr key={year.year}>
                  <td>{year.year}</td>
                  <td>{formatDate(year.bestDay)}</td>
                  <td className="text-right">{formatEnergy(year.energyKwh)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      </div>
    </>
  );
}

function formatTonnes(tonnes: number): string {
  return `${new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 }).format(tonnes)} t`;
}

function RecordCard({ label, value, note }: { label: string; value: string; note: string }) {
  return (
    <div className="card">
      <dt className="text-sm text-muted">{label}</dt>
      <dd className="font-display text-3xl font-semibold tabular-nums">{value}</dd>
      <dd className="text-sm text-muted">{note}</dd>
    </div>
  );
}
