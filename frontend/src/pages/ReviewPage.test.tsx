import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { mockApi, review, reviewYears } from '../test/fixtures';

describe('ReviewPage', () => {
  it('shows the newest year by default', async () => {
    mockApi();
    render(<App path="/rueckblick" />);
    expect(document.title).toBe('Jahresrückblick – SingoldStrom');
    expect(await screen.findByRole('heading', { level: 1, name: 'Jahresrückblick 2025' })).toBeInTheDocument();
    expect(await screen.findByText('26.570 MWh')).toBeInTheDocument();
    expect(screen.getByText('10 % mehr als im Vorjahr')).toBeInTheDocument();
    // Best and worst month also appear in the month table once the chart has loaded
    expect(screen.getAllByText(/Juni 2025/).length).toBeGreaterThan(0);
    expect(screen.getAllByText(/Dezember 2025/).length).toBeGreaterThan(0);
    const buildout = screen.getByRole('list', { name: 'Zubau 2025' });
    expect(within(buildout).getByText('120')).toBeInTheDocument();
    expect(within(buildout).getByText('3,1 MWp')).toBeInTheDocument();
    expect(screen.getByText(/9\.140 t CO₂/)).toBeInTheDocument();
    expect(screen.getByText(/stieg von 2,9 % auf 4,1 %/)).toBeInTheDocument();
    expect(screen.getByText(/Jahresverbrauch von rund/)).toBeInTheDocument();
    expect(await screen.findByRole('table', { name: 'Sonnenstrom je Monat 2025' })).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Geschätzter Sonnenstrom je Monat 2025' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Schätzung aus Wetterarchivdaten/ })).toHaveAttribute('href', '/methodik#rueckblick');
    const nav = screen.getByRole('navigation', { name: 'Jahr wählen' });
    expect(within(nav).getByRole('link', { name: '2025' })).toHaveAttribute('aria-current', 'page');
    expect(within(nav).getByRole('link', { name: '2024' })).toHaveAttribute('href', '/rueckblick/2024');
  });

  it('lists the monthly reports below the year, the running month with its days so far', async () => {
    mockApi();
    render(<App path="/rueckblick" />);
    const list = within(await screen.findByRole('region', { name: 'Monatsberichte' }));
    expect(list.getByRole('link', { name: /November 2026.*612,3 MWh$/ })).toHaveAttribute('href', '/rueckblick/2026/11');
    expect(list.getByRole('link', { name: /Dezember 2026.*148,2 MWh · bisher 16 Tage/ })).toHaveAttribute('href', '/rueckblick/2026/12');
  });

  it('leaves out the monthly reports without any month', async () => {
    mockApi({ '/api/months': { months: [] } });
    render(<App path="/rueckblick" />);
    expect(await screen.findByText('26.570 MWh')).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Monatsberichte' })).not.toBeInTheDocument();
  });

  it('shows a dash when the capacities of the year are withheld', async () => {
    mockApi({ '/api/review/2025': { ...review, buildout: { ...review.buildout, addedKwp: null, addedStorageKwh: null } } });
    render(<App path="/rueckblick/2025" />);
    const buildout = await screen.findByRole('list', { name: 'Zubau 2025' });
    expect(within(buildout).getAllByText('–')).toHaveLength(2);
  });

  it('shows an older year without previous year, CO₂ and electric car share', async () => {
    mockApi();
    render(<App path="/rueckblick/2024" />);
    expect(await screen.findByRole('heading', { level: 1, name: 'Jahresrückblick 2024' })).toBeInTheDocument();
    await screen.findByRole('table', { name: 'Sonnenstrom je Monat 2024' });
    expect(screen.queryByText(/als im Vorjahr/)).not.toBeInTheDocument();
    expect(screen.queryByText(/t CO₂/)).not.toBeInTheDocument();
    expect(screen.queryByText(/E-Auto-Anteil/)).not.toBeInTheDocument();
  });

  it('names the factor year when it differs and a falling share neutrally', async () => {
    mockApi({
      '/api/review/2025': {
        ...review,
        co2: { tonnes: 9140.1, hydroTonnes: null, factorYear: 2024 },
        evShare: { from: { period: '2025-01-01', sharePercent: 4.1 }, to: { period: '2026-01-01', sharePercent: 3.9 } },
      },
    });
    render(<App path="/rueckblick/2025" />);
    expect(await screen.findByText(/mit dem Faktor für 2024/)).toBeInTheDocument();
    expect(screen.getByText(/änderte sich von 4,1 % auf 3,9 %/)).toBeInTheDocument();
  });

  it('shows hydropower as its own expected yield and adds its CO₂', async () => {
    mockApi({
      '/api/review/2025': {
        ...review,
        hydro: { units: 6, capacityKw: 2760, annualMwh: 11404, fullLoadHours: 4132 },
        co2: { tonnes: 9140.1, hydroTonnes: 3923, factorYear: 2025 },
      },
    });
    render(<App path="/rueckblick/2025" />);
    const line = await screen.findByTestId('review-hydro');
    expect(line).toHaveTextContent('Wasserkraft: rund 11.404 MWh erwartet');
    expect(line).toHaveTextContent('2.760 kW × 4.132 Volllaststunden');
    expect(line).toHaveTextContent('keine Monatswerte');
    // 9.140,1 t + 3.923 t
    expect(screen.getByTestId('review-co2')).toHaveTextContent('Rund 13.063 t CO₂ vermieden, davon 3.923 t durch Wasserkraft');
    // The headline stays the sun alone
    expect(screen.getByText('26.570 MWh')).toBeInTheDocument();
  });

  it('shows no hydropower line without hydropower', async () => {
    mockApi({ '/api/review/2025': { ...review, hydro: null, co2: { tonnes: 9140.1, hydroTonnes: null, factorYear: 2025 } } });
    render(<App path="/rueckblick/2025" />);
    expect(await screen.findByTestId('review-co2')).toHaveTextContent('Rund 9.140 t CO₂ vermieden.');
    expect(screen.queryByTestId('review-hydro')).not.toBeInTheDocument();
    expect(screen.queryByText(/davon/)).not.toBeInTheDocument();
  });

  it('explains a missing year and links the available ones', async () => {
    mockApi();
    render(<App path="/rueckblick/2019" />);
    expect(await screen.findByText('Für 2019 liegt noch kein Rückblick vor.')).toBeInTheDocument();
    // Linked in the year navigation and in the message
    const links = screen.getAllByRole('link', { name: '2025' });
    expect(links.length).toBe(2);
    expect(links.every((link) => link.getAttribute('href') === '/rueckblick/2025')).toBe(true);
  });

  it('says so when there is no year at all', async () => {
    mockApi({ '/api/review': { ...reviewYears, years: [] } });
    render(<App path="/rueckblick" />);
    expect(await screen.findByText(/Noch kein Jahresrückblick/)).toBeInTheDocument();
    expect(screen.queryByRole('navigation', { name: 'Jahr wählen' })).not.toBeInTheDocument();
  });

  it('shows an error when the years cannot be loaded', async () => {
    mockApi({}, ['/api/review']);
    render(<App path="/rueckblick" />);
    expect(await screen.findByText('Der Jahresrückblick konnte nicht geladen werden.')).toBeInTheDocument();
  });

  it('shows an error when the year cannot be loaded', async () => {
    mockApi({}, ['/api/review/2025']);
    render(<App path="/rueckblick" />);
    expect(await screen.findByText('Jahresrückblick konnte nicht geladen werden.')).toBeInTheDocument();
  });
});
