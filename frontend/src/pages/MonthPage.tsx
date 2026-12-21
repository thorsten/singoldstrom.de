import type { MonthReport } from '../api/types';
import { Placeholder } from '../components/dashboard/Placeholder';
import { monthChange, monthLabel, monthPath } from '../components/review/reviewText';
import { useApi } from '../hooks/useApi';
import { formatDate, formatDateTime, formatDuration, formatEnergy, formatEuro, formatNumber, formatPeak, formatPower } from '../lib/format';

/**
 * Monatsbericht unter /rueckblick/JJJJ/MM: Summe der Tageswerte des Dashboards, sonnigster Tag, Zubau, Marktwert und CO₂.
 * Anders als der Jahresrückblick gibt es ihn auch für den laufenden Monat, dann mit den Tagen bis gestern.
 */
export function MonthPage({ month }: { month: string }) {
  const report = useApi<MonthReport>(`/api/months/${month}`);
  const label = monthLabel(month);

  return (
    <>
      <div className="bg-hero pb-16 pt-6 text-white">
        <div className="container-page">
          <h1 className="font-display text-4xl font-semibold sm:text-5xl">Monatsbericht {label}</h1>
          <p className="mt-3 max-w-2xl text-hero-muted">
            Ein Monat Sonnenstrom und Ausbau in Schwabmünchen.{' '}
            <a className="underline hover:text-white" href="/methodik#monatsbericht">
              Summe der täglichen Schätzungen
            </a>
            .
          </p>
          <nav aria-label="Monat wählen" className="mt-4 flex flex-wrap gap-2">
            {report.status === 'ok' && report.data.previous ? <MonthLink month={report.data.previous} prefix="← " /> : null}
            <a href="/rueckblick#monate" className="inline-flex min-h-11 items-center rounded-full px-4 underline">
              Alle Monate
            </a>
            {report.status === 'ok' && report.data.next ? <MonthLink month={report.data.next} suffix=" →" /> : null}
          </nav>
        </div>
      </div>
      <div className="container-page -mt-10 space-y-8">
        {report.status === 'error' ? (
          <div className="card">
            <p role="alert">Für {label} liegt kein Monatsbericht vor.</p>
            <p className="mt-2">
              <a className="underline" href="/rueckblick#monate">
                Zu den verfügbaren Monaten
              </a>
            </p>
          </div>
        ) : report.status === 'loading' ? (
          <Placeholder state="loading" label="Monatsbericht" />
        ) : (
          <Report data={report.data} label={label} />
        )}
      </div>
    </>
  );
}

function MonthLink({ month, prefix = '', suffix = '' }: { month: string; prefix?: string; suffix?: string }) {
  return (
    <a href={monthPath(month)} className="inline-flex min-h-11 items-center rounded-full px-4 underline">
      {prefix}
      {monthLabel(month)}
      {suffix}
    </a>
  );
}

function Report({ data, label }: { data: MonthReport; label: string }) {
  const hidden = `erst ab ${formatNumber(data.buildout.minGroup)}`;

  return (
    <>
      <section className="card">
        <p className="text-sm text-muted">Geschätzter Sonnenstrom im {label}</p>
        <p className="mt-1 font-display text-5xl font-semibold tabular-nums">{formatEnergy(data.energyKwh)}</p>
        {data.complete ? null : (
          <p className="mt-2" data-testid="month-incomplete">
            Bisher {formatNumber(data.days)} von {formatNumber(data.daysInMonth)} Tagen. Der Monat ist noch nicht vollständig.
          </p>
        )}
        {data.lastYear ? (
          <p className="mt-2" data-testid="month-last-year">
            {data.complete
              ? `${monthChange(data.energyKwh, data.lastYear.energyKwh, data.lastYear.month)} (${formatEnergy(data.lastYear.energyKwh)}).`
              : `Im ganzen ${monthLabel(data.lastYear.month)} waren es rund ${formatEnergy(data.lastYear.energyKwh)}.`}{' '}
            <span className="text-muted">Der Vorjahreswert ist anders gerechnet ({data.lastYear.source}) und nur ein grober Vergleich.</span>
          </p>
        ) : null}
        {data.bestDay ? (
          <p className="mt-2">
            Sonnigster Tag: {formatDate(data.bestDay.day)} mit {formatEnergy(data.bestDay.energyKwh)}.
          </p>
        ) : null}
        {data.peak ? (
          <p className="mt-2">
            Höchste Leistung: {formatPower(data.peak.kw)} am {formatDateTime(data.peak.at)}.
          </p>
        ) : null}
        {data.co2 ? (
          <p className="mt-2" data-testid="month-co2">
            Rund {formatNumber(data.co2.tonnes)} t CO₂ vermieden (mit dem Faktor für {data.co2.factorYear}).
          </p>
        ) : null}
      </section>

      <section aria-labelledby="month-buildout-heading" className="card">
        <h2 id="month-buildout-heading" className="text-h2 font-semibold">
          Zubau im {label}
        </h2>
        <ul aria-label={`Zubau im ${label}`} className="mt-4 grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-3">
          <Figure label="Neue Solaranlagen" value={formatNumber(data.buildout.addedUnits)} />
          <Figure
            label="Neue Solarleistung"
            value={data.buildout.addedKwp === null ? '–' : formatPeak(data.buildout.addedKwp)}
            {...(data.buildout.addedKwp === null ? { note: `${hidden} Anlagen` } : {})}
          />
          <Figure label="Neue Balkonkraftwerke" value={formatNumber(data.buildout.addedBalconyUnits)} />
          <Figure label="Neue Speicher" value={formatNumber(data.buildout.addedStorageUnits)} />
          <Figure
            label="Neue Speicherkapazität"
            value={data.buildout.addedStorageKwh === null ? '–' : `${formatNumber(data.buildout.addedStorageKwh)} kWh`}
            {...(data.buildout.addedStorageKwh === null ? { note: `${hidden} Speichern` } : {})}
          />
        </ul>
        <p className="mt-4 text-sm text-muted">
          Gezählt wird nach dem Datum der Inbetriebnahme im Marktstammdatenregister. Viele Anlagen werden erst Wochen später
          gemeldet, die Zahlen der letzten Monate steigen deshalb noch. Leistung und Kapazität nennen wir erst ab{' '}
          {formatNumber(data.buildout.minGroup)} Anlagen, damit sich keine einzelne Anlage ablesen lässt.
        </p>
      </section>

      {data.market ? (
        <section aria-labelledby="month-market-heading" className="card">
          <h2 id="month-market-heading" className="text-h2 font-semibold">
            Sonnenstrom am Strommarkt
          </h2>
          <ul aria-label={`Strommarkt im ${label}`} className="mt-4 grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-3">
            <Figure label="Geschätzter Marktwert" value={formatEuro(data.market.valueEur)} />
            <Figure label="Negative Preise" value={formatDuration(data.market.negativeHours)} />
            <Figure label="Dabei erzeugt" value={formatEnergy(data.market.negativeEnergyKwh)} />
          </ul>
          <p className="mt-4 text-sm text-muted">
            {data.market.days < data.days ? `Preise liegen für ${formatNumber(data.market.days)} von ${formatNumber(data.days)} Tagen vor. ` : ''}
            {data.market.attribution}
          </p>
        </section>
      ) : null}
    </>
  );
}

function Figure({ label, value, note }: { label: string; value: string; note?: string }) {
  return (
    <li className="rounded-card border border-line p-4">
      <span className="block text-sm text-muted">{label}</span>
      <span className="mt-1 block font-display text-2xl font-semibold tabular-nums">{value}</span>
      {note ? <span className="mt-1 block text-sm text-muted">{note}</span> : null}
    </li>
  );
}
