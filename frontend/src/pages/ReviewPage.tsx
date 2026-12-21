import { lazy, Suspense } from 'react';
import type { Meta, Months, Review, ReviewYears } from '../api/types';
import { Placeholder } from '../components/dashboard/Placeholder';
import { monthLabel, monthPath, yearChange, yearlySentences } from '../components/review/reviewText';
import { useApi } from '../hooks/useApi';
import { formatDate, formatEnergy, formatNumber, formatPeak } from '../lib/format';

// Recharts erst nachladen, damit die Jahressumme sofort steht
const ReviewMonthsChart = lazy(() =>
  import('../components/review/ReviewMonthsChart').then((module) => ({ default: module.ReviewMonthsChart })),
);

export function ReviewPage({ year }: { year: number | null }) {
  const years = useApi<ReviewYears>('/api/review');
  const selected = year ?? (years.status === 'ok' ? (years.data.years[0] ?? null) : null);

  return (
    <>
      <div className="bg-hero pb-16 pt-6 text-white">
        <div className="container-page">
          <h1 className="font-display text-4xl font-semibold sm:text-5xl">Jahresrückblick{selected !== null ? ` ${selected}` : ''}</h1>
          <p className="mt-3 max-w-2xl text-hero-muted">
            Ein Jahr Sonnenstrom und Ausbau in Schwabmünchen.{' '}
            <a className="underline hover:text-white" href="/methodik#rueckblick">
              Schätzung aus Wetterarchivdaten
            </a>
            .
          </p>
          {years.status === 'ok' && years.data.years.length > 0 ? (
            <nav aria-label="Jahr wählen" className="mt-4 flex flex-wrap gap-2">
              {years.data.years.map((item) => (
                <a
                  key={item}
                  href={`/rueckblick/${item}`}
                  aria-current={item === selected ? 'page' : undefined}
                  className="inline-flex min-h-11 items-center rounded-full px-4 underline aria-[current=page]:bg-white/15 aria-[current=page]:no-underline"
                >
                  {item}
                </a>
              ))}
            </nav>
          ) : null}
        </div>
      </div>
      <div className="container-page -mt-10 space-y-8">
        {years.status === 'error' ? (
          <p role="alert" className="card">
            Der Jahresrückblick konnte nicht geladen werden.
          </p>
        ) : years.status === 'loading' ? (
          <Placeholder state="loading" label="Jahresrückblick" />
        ) : selected === null ? (
          <p className="card">Noch kein Jahresrückblick. Der erste erscheint, sobald die Wetterdaten eines ganzen Jahres vorliegen.</p>
        ) : years.data.years.includes(selected) ? (
          <ReviewYear year={selected} />
        ) : (
          <div className="card">
            <p>Für {selected} liegt noch kein Rückblick vor.</p>
            <p className="mt-2">
              Verfügbar:{' '}
              {years.data.years.map((item, index) => (
                <span key={item}>
                  {index > 0 ? ', ' : ''}
                  <a className="underline" href={`/rueckblick/${item}`}>
                    {item}
                  </a>
                </span>
              ))}
            </p>
          </div>
        )}
        <MonthList />
      </div>
    </>
  );
}

/** Monatsberichte aus den Tageswerten des Dashboards; es gibt sie auch für Monate, deren Jahr noch keinen Rückblick hat */
function MonthList() {
  const months = useApi<Months>('/api/months');
  if (months.status !== 'ok' || months.data.months.length === 0) {
    return null;
  }

  return (
    <section id="monate" aria-labelledby="months-heading" className="card scroll-mt-6">
      <h2 id="months-heading" className="text-h2 font-semibold">
        Monatsberichte
      </h2>
      <p className="mt-2 text-muted">
        Je Monat: Sonnenstrom aus den täglichen Schätzungen, sonnigster Tag, Zubau und Marktwert. Der laufende Monat zählt bis
        gestern.
      </p>
      <ul className="mt-4 grid grid-cols-[minmax(0,1fr)] gap-x-8 sm:grid-cols-2 lg:grid-cols-3">
        {months.data.months.map((month) => (
          <li key={month.month} className="border-b border-line">
            <a href={monthPath(month.month)} className="flex min-h-11 items-center justify-between gap-4 py-2">
              <span className="underline">{monthLabel(month.month)}</span>
              <span className="text-sm text-muted tabular-nums">
                {formatEnergy(month.energyKwh)}
                {month.complete ? '' : ` · bisher ${formatNumber(month.days)} Tage`}
              </span>
            </a>
          </li>
        ))}
      </ul>
    </section>
  );
}

function ReviewYear({ year }: { year: number }) {
  const review = useApi<Review>(`/api/review/${year}`);
  const meta = useApi<Meta>('/api/meta');
  if (review.status !== 'ok') {
    return <Placeholder state={review.status} label="Jahresrückblick" />;
  }
  const data = review.data;
  const sentences = meta.status === 'ok' ? yearlySentences(data.energyMwh * 1000, meta.data.equivalents) : [];

  return (
    <>
      <section className="card">
        <p className="text-sm text-muted">Geschätzter Sonnenstrom {data.year}</p>
        <p className="mt-1 font-display text-5xl font-semibold tabular-nums">{formatNumber(data.energyMwh)} MWh</p>
        {data.previousYear ? <p className="mt-2">{yearChange(data.energyMwh, data.previousYear.energyMwh)}</p> : null}
        <p className="mt-2">
          Sonnigster Monat: {monthLabel(data.bestMonth.month)} ({formatNumber(data.bestMonth.energyMwh)} MWh), schwächster:{' '}
          {monthLabel(data.worstMonth.month)} ({formatNumber(data.worstMonth.energyMwh)} MWh).
        </p>
        {sentences.map((sentence) => (
          <p key={sentence} className="mt-2 text-muted">
            {sentence}
          </p>
        ))}
        {data.hydro ? (
          <p className="mt-2" data-testid="review-hydro">
            Wasserkraft: rund {formatNumber(data.hydro.annualMwh)} MWh erwartet ({formatNumber(data.hydro.capacityKw)} kW ×{' '}
            {formatNumber(data.hydro.fullLoadHours)} Volllaststunden). Das ist ein langjähriger Mittelwert, keine Messung; für die
            Wasserkraft gibt es keine Monatswerte.{' '}
            <a className="underline" href="/methodik#wasserkraft">
              So rechnen wir
            </a>
          </p>
        ) : null}
        {data.co2 ? (
          <p className="mt-2" data-testid="review-co2">
            Rund {formatNumber(data.co2.tonnes + (data.co2.hydroTonnes ?? 0))} t CO₂ vermieden
            {data.co2.hydroTonnes !== null ? `, davon ${formatNumber(data.co2.hydroTonnes)} t durch Wasserkraft` : ''}
            {data.co2.factorYear !== data.year ? ` (mit dem Faktor für ${data.co2.factorYear})` : ''}.
          </p>
        ) : null}
      </section>

      <Suspense fallback={<Placeholder state="loading" label="Sonnenstrom je Monat" />}>
        <ReviewMonthsChart review={data} />
      </Suspense>

      <section aria-labelledby="review-buildout-heading" className="card">
        <h2 id="review-buildout-heading" className="text-h2 font-semibold">
          Zubau {data.year}
        </h2>
        <ul aria-label={`Zubau ${data.year}`} className="mt-4 grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-3">
          <Figure label="Neue Solarleistung" value={data.buildout.addedKwp === null ? '–' : formatPeak(data.buildout.addedKwp)} />
          <Figure label="Neue Solaranlagen" value={formatNumber(data.buildout.addedUnits)} />
          <Figure
            label="Neue Speicher"
            value={data.buildout.addedStorageKwh === null ? '–' : `${formatNumber(data.buildout.addedStorageKwh)} kWh`}
          />
          <Figure label="Neue Balkonkraftwerke" value={formatNumber(data.buildout.balcony.added)} />
          <Figure label="Neue Ladepunkte" value={formatNumber(data.buildout.addedChargePoints)} />
        </ul>
      </section>

      {data.evShare ? (
        <section className="card">
          <h2 className="text-h2 font-semibold">E-Auto-Anteil</h2>
          <p className="mt-2">
            Der Anteil der Pkw mit Elektroantrieb {data.evShare.to.sharePercent > data.evShare.from.sharePercent ? 'stieg' : 'änderte sich'} von{' '}
            {formatNumber(data.evShare.from.sharePercent, 1)} % auf {formatNumber(data.evShare.to.sharePercent, 1)} % (
            {formatDate(data.evShare.from.period)} bis {formatDate(data.evShare.to.period)}, Kraftfahrt-Bundesamt).
          </p>
        </section>
      ) : null}

      <p className="text-sm text-muted">Quelle der Erzeugung: {data.source}.</p>
    </>
  );
}

function Figure({ label, value }: { label: string; value: string }) {
  return (
    <li className="rounded-card border border-line p-4">
      <span className="block text-sm text-muted">{label}</span>
      <span className="mt-1 block font-display text-2xl font-semibold tabular-nums">{value}</span>
    </li>
  );
}
