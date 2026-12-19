import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { mockApi } from '../test/fixtures';
import { HomePage } from './HomePage';

vi.mock('../components/charging/StationMap', () => ({ default: () => <div data-testid="map" /> }));

describe('HomePage', () => {
  it('renders the dashboard from the API', async () => {
    mockApi();
    render(<HomePage />);

    expect(await screen.findByTestId('live-kw')).toHaveTextContent('8.412');
    expect(await screen.findByRole('img', { name: /Tagesverlauf|PV-Erzeugung heute/ })).toBeInTheDocument();
    expect(await screen.findByText('Installierte PV-Leistung')).toBeInTheDocument();
    expect(screen.getByText('25,1 MWp')).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Ausbau' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Sonnenstrom am Strommarkt' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Wer erzeugt den Strom?' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Ladesäulen' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Karte und Liste ansehen' })).toHaveAttribute('href', '/ladesaeulen');
    // The map lives on its own page now: Leaflet is not loaded on the dashboard
    expect(screen.queryByTestId('map')).not.toBeInTheDocument();
    expect(screen.getByRole('region', { name: 'Jetzt grün laden' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Zu den Ladesäulen' })).toHaveAttribute('href', '/ladesaeulen');
  });

  it('hides the green hint when the estimate is low', async () => {
    const { summary } = await import('../test/fixtures');
    mockApi({ '/api/summary': { ...summary, live: { ...summary.live, greenCharging: false } } });
    render(<HomePage />);

    expect(await screen.findByTestId('live-kw')).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Jetzt grün laden' })).not.toBeInTheDocument();
  });

  it('warns about stale data', async () => {
    const { summary } = await import('../test/fixtures');
    mockApi({ '/api/summary': { ...summary, dataStatus: { stale: true, problems: ['Der letzte Import der Anlagendaten ist fehlgeschlagen.'] } } });
    render(<HomePage />);

    expect(await screen.findByText('Daten veraltet')).toBeInTheDocument();
    expect(screen.getByText('Der letzte Import der Anlagendaten ist fehlgeschlagen.')).toBeInTheDocument();
  });

  it('shows loading and error states', async () => {
    mockApi({}, ['/api/summary', '/api/generation', '/api/buildout', '/api/segments', '/api/charging-stations']);
    render(<HomePage />);

    expect(screen.getAllByRole('status').length).toBeGreaterThan(0);
    expect(screen.getByRole('heading', { name: 'Schwabmünchen erzeugt gerade' })).toBeInTheDocument();
    expect(await screen.findByText('Die Live-Schätzung konnte nicht geladen werden.')).toBeInTheDocument();
    expect(screen.getByTestId('live-kw')).toHaveTextContent('–');
    expect(await screen.findByText('Tagesverlauf konnte nicht geladen werden.')).toBeInTheDocument();
    expect(await screen.findByText('Nutzungsbereiche konnte nicht geladen werden.')).toBeInTheDocument();
    expect(await screen.findByText('Ausbau konnte nicht geladen werden.')).toBeInTheDocument();
    expect(await screen.findByText('Ladesäulen konnte nicht geladen werden.')).toBeInTheDocument();
  });

  it('shows the best times card', async () => {
    mockApi();
    render(<HomePage />);
    expect(await screen.findByRole('heading', { name: 'Beste Zeit für Strom' })).toBeInTheDocument();
  });

  it('shows a placeholder when the best times fail', async () => {
    mockApi({}, ['/api/best-times']);
    render(<HomePage />);
    expect(await screen.findByText('Beste Zeit für Strom konnte nicht geladen werden.')).toBeInTheDocument();
  });
});
