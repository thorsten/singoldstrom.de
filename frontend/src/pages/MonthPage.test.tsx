import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { mockApi, monthReport } from '../test/fixtures';

describe('MonthPage', () => {
  it('shows a complete month with comparison, best day, buildout, market and CO₂', async () => {
    mockApi();
    render(<App path="/rueckblick/2026/11" />);

    expect(document.title).toBe('Monatsbericht – SingoldStrom');
    expect(screen.getByRole('heading', { level: 1, name: 'Monatsbericht November 2026' })).toBeInTheDocument();
    expect(await screen.findByText('612,3 MWh')).toBeInTheDocument();
    expect(screen.queryByTestId('month-incomplete')).not.toBeInTheDocument();
    expect(screen.getByTestId('month-last-year')).toHaveTextContent('12 % mehr als im November 2025 (548,9 MWh).');
    expect(screen.getByTestId('month-last-year')).toHaveTextContent('anders gerechnet (Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur)');
    expect(screen.getByText('Sonnigster Tag: 04.11.2026 mit 41,3 MWh.')).toBeInTheDocument();
    expect(screen.getByText('Höchste Leistung: 9.841 kW am 04.11.2026, 12:30.')).toBeInTheDocument();
    expect(screen.getByTestId('month-co2')).toHaveTextContent('Rund 233 t CO₂ vermieden (mit dem Faktor für 2024).');

    const buildout = within(screen.getByRole('list', { name: 'Zubau im November 2026' }));
    expect(buildout.getByText('9')).toBeInTheDocument();
    expect(buildout.getByText('88 kWp')).toBeInTheDocument();
    expect(buildout.getByText('71 kWh')).toBeInTheDocument();
    expect(screen.getByText(/erst Wochen später\s+gemeldet/)).toBeInTheDocument();

    const market = within(screen.getByRole('list', { name: 'Strommarkt im November 2026' }));
    expect(market.getByText('52.311 €')).toBeInTheDocument();
    expect(market.getByText('6 Stunden 30 Minuten')).toBeInTheDocument();
    expect(market.getByText('18,4 MWh')).toBeInTheDocument();
    // Under the figures and in the footer
    expect(screen.getAllByText(/SMARD\.de/).length).toBeGreaterThanOrEqual(2);
    expect(screen.queryByText(/Preise liegen für/)).not.toBeInTheDocument();

    const nav = within(screen.getByRole('navigation', { name: 'Monat wählen' }));
    expect(nav.getByRole('link', { name: 'Dezember 2026 →' })).toHaveAttribute('href', '/rueckblick/2026/12');
    expect(nav.getByRole('link', { name: 'Alle Monate' })).toHaveAttribute('href', '/rueckblick#monate');
    expect(nav.queryByRole('link', { name: /←/ })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Summe der täglichen Schätzungen' })).toHaveAttribute('href', '/methodik#monatsbericht');
  });

  it('marks the running month, hides small groups and leaves out what is missing', async () => {
    mockApi();
    render(<App path="/rueckblick/2026/12" />);

    expect(await screen.findByText('148,2 MWh')).toBeInTheDocument();
    expect(screen.getByTestId('month-incomplete')).toHaveTextContent('Bisher 16 von 31 Tagen.');
    // No percentage against a whole month
    expect(screen.getByTestId('month-last-year')).toHaveTextContent('Im ganzen Dezember 2025 waren es rund 301,0 MWh.');
    expect(screen.queryByText(/Höchste Leistung/)).not.toBeInTheDocument();
    expect(screen.queryByTestId('month-co2')).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Sonnenstrom am Strommarkt' })).not.toBeInTheDocument();

    const buildout = within(screen.getByRole('list', { name: 'Zubau im Dezember 2026' }));
    expect(buildout.getAllByText('–')).toHaveLength(2);
    expect(buildout.getByText('erst ab 3 Anlagen')).toBeInTheDocument();
    expect(buildout.getByText('erst ab 3 Speichern')).toBeInTheDocument();
    expect(within(screen.getByRole('navigation', { name: 'Monat wählen' })).getByRole('link', { name: '← November 2026' })).toHaveAttribute(
      'href',
      '/rueckblick/2026/11',
    );
  });

  it('says so when less or the same came together than the year before, and when prices are missing for some days', async () => {
    mockApi({
      '/api/months/2026-11': {
        ...monthReport,
        energyKwh: 500_000,
        lastYear: null,
        bestDay: null,
        market: monthReport.market ? { ...monthReport.market, days: 28 } : null,
      },
    });
    render(<App path="/rueckblick/2026/11" />);

    expect(await screen.findByText('500,0 MWh')).toBeInTheDocument();
    expect(screen.queryByTestId('month-last-year')).not.toBeInTheDocument();
    expect(screen.queryByText(/Sonnigster Tag/)).not.toBeInTheDocument();
    expect(screen.getByText(/Preise liegen für 28 von 30 Tagen vor\./)).toBeInTheDocument();
  });

  it('tells when there is no report for the month', async () => {
    mockApi();
    render(<App path="/rueckblick/2020/01" />);

    expect(await screen.findByRole('alert')).toHaveTextContent('Für Januar 2020 liegt kein Monatsbericht vor.');
    expect(screen.getByRole('link', { name: 'Zu den verfügbaren Monaten' })).toHaveAttribute('href', '/rueckblick#monate');
  });

  it('is no page for an address that is no month', () => {
    mockApi();
    render(<App path="/rueckblick/2026/13" />);

    expect(screen.queryByRole('heading', { name: /Monatsbericht/ })).not.toBeInTheDocument();
  });
});
