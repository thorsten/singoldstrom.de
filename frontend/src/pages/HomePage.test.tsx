import { render, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { mockApi } from '../test/fixtures';
import { HomePage } from './HomePage';


describe('HomePage', () => {
  it('renders the dashboard from the API', async () => {
    mockApi();
    render(<HomePage />);

    expect(await screen.findByTestId('live-kw')).toHaveTextContent('8.412');
    expect(await screen.findByTestId('equivalent')).toHaveTextContent('Das reicht für den Tagesbedarf von 2.560 Haushalten.');
    expect(await screen.findByRole('img', { name: /Tagesverlauf|PV-Erzeugung heute/ })).toBeInTheDocument();
    expect(await screen.findByText('Installierte PV-Leistung')).toBeInTheDocument();
    expect(screen.getByText('25,1 MWp')).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Ausbau' })).toBeInTheDocument();
    expect(screen.getByTestId('new-this-week')).toHaveTextContent('davon 5 Balkonkraftwerke');
    expect(await screen.findByRole('heading', { name: 'Sonnenstrom am Strommarkt' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Wer erzeugt den Strom?' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Was macht die Stadt selbst?' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Balkonkraftwerke' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Wasserkraft' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Ausrichtung der Anlagen' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Ende der EEG-Förderung' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Batteriespeicher im Detail' })).toBeInTheDocument();
    // Charging stations live on their own page; the dashboard only links there
    expect(screen.queryByRole('heading', { name: 'Ladesäulen' })).not.toBeInTheDocument();
    expect(screen.getByRole('region', { name: 'Jetzt grün laden' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Zu den Ladesäulen' })).toHaveAttribute('href', '/ladesaeulen');
    // Renders the whole page and runs about 15 role queries over it; under coverage in Docker on macOS it took over 5 s
  }, 15_000);

  it('hides the green hint when the estimate is low', async () => {
    const { summary } = await import('../test/fixtures');
    mockApi({ '/api/summary': { ...summary, live: { ...summary.live, greenCharging: false } } });
    render(<HomePage />);

    expect(await screen.findByTestId('live-kw')).toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Jetzt grün laden' })).not.toBeInTheDocument();
  });

  it('draws the forecast for Germany behind the day curve and survives its failure', async () => {
    mockApi();
    const first = render(<HomePage />);
    expect(await screen.findByRole('button', { name: 'Solar Deutschland' })).toBeInTheDocument();
    first.unmount();

    mockApi({}, ['/api/grid/forecast']);
    render(<HomePage />);
    expect(await screen.findByRole('img', { name: /Spitze 9\.000 kW/ })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Deutschland/ })).not.toBeInTheDocument();
  });

  it('shows the solar share next to Germany and survives its failure', async () => {
    mockApi();
    const first = render(<HomePage />);
    expect(await screen.findByTestId('solar-share')).toHaveTextContent('in Deutschland 24 %');
    first.unmount();

    mockApi({}, ['/api/solar-share']);
    render(<HomePage />);
    expect(await screen.findByTestId('live-kw')).toHaveTextContent('8.412');
    expect(screen.queryByTestId('solar-share')).not.toBeInTheDocument();
  });

  it('leaves out the hydropower card without a successful answer or without units', async () => {
    const { hydro } = await import('../test/fixtures');
    mockApi({ '/api/hydro': { ...hydro, units: 0 } });
    const { unmount } = render(<HomePage />);
    expect(await screen.findByTestId('live-kw')).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Balkonkraftwerke' })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Wasserkraft' })).not.toBeInTheDocument();
    unmount();

    mockApi({}, ['/api/hydro']);
    render(<HomePage />);
    expect(await screen.findByRole('heading', { name: 'Balkonkraftwerke' })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Wasserkraft' })).not.toBeInTheDocument();
  });

  it('compares kWp per inhabitant below the buildout chart', async () => {
    mockApi();
    render(<HomePage />);

    expect(await screen.findByRole('heading', { name: 'Sonnenstrom pro Kopf' })).toBeInTheDocument();
    const buildout = await screen.findByRole('heading', { name: 'Ausbau' });
    const card = screen.getByRole('heading', { name: 'Sonnenstrom pro Kopf' });
    expect(buildout.compareDocumentPosition(card) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    const municipal = await screen.findByRole('heading', { name: 'Was macht die Stadt selbst?' });
    expect(card.compareDocumentPosition(municipal) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });

  it('leaves out the comparison without a successful answer or without areas', async () => {
    const { comparison } = await import('../test/fixtures');
    mockApi({ '/api/comparison': { ...comparison, areas: [] } });
    const { unmount } = render(<HomePage />);
    expect(await screen.findByRole('heading', { name: 'Balkonkraftwerke' })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Sonnenstrom pro Kopf' })).not.toBeInTheDocument();
    unmount();

    mockApi({}, ['/api/comparison']);
    render(<HomePage />);
    expect(await screen.findByRole('heading', { name: 'Balkonkraftwerke' })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Sonnenstrom pro Kopf' })).not.toBeInTheDocument();
  });

  it('warns about stale data', async () => {
    const { summary } = await import('../test/fixtures');
    mockApi({ '/api/summary': { ...summary, dataStatus: { stale: true, problems: ['Der letzte Import der Anlagendaten ist fehlgeschlagen.'] } } });
    render(<HomePage />);

    expect(await screen.findByText('Daten veraltet')).toBeInTheDocument();
    expect(screen.getByText('Der letzte Import der Anlagendaten ist fehlgeschlagen.')).toBeInTheDocument();
  });

  it('shows loading and error states', async () => {
    mockApi({}, ['/api/summary', '/api/generation', '/api/buildout', '/api/segments']);
    render(<HomePage />);

    expect(screen.getAllByRole('status').length).toBeGreaterThan(0);
    expect(screen.getByRole('heading', { name: 'Schwabmünchen erzeugt gerade' })).toBeInTheDocument();
    expect(await screen.findByText('Die Live-Schätzung konnte nicht geladen werden.')).toBeInTheDocument();
    expect(screen.getByTestId('live-kw')).toHaveTextContent('–');
    expect(await screen.findByText('Tagesverlauf konnte nicht geladen werden.')).toBeInTheDocument();
    expect(await screen.findByText('Nutzungsbereiche konnte nicht geladen werden.')).toBeInTheDocument();
    expect(await screen.findByText('Ausbau konnte nicht geladen werden.')).toBeInTheDocument();
  });

  it('shows the key figures as placeholders until the summary is there', async () => {
    mockApi();
    render(<HomePage />);

    const figures = screen.getByRole('region', { name: 'Kennzahlen' });
    expect(within(figures).getAllByText('–')).toHaveLength(4);
    expect(document.querySelectorAll('p[data-reserved]')).toHaveLength(4);
    expect(await within(figures).findByText('25,1 MWp')).toBeInTheDocument();
    expect(within(figures).queryByText('–')).toBeNull();
    await waitFor(() => expect(document.querySelector('[data-reserved]')).toBeNull());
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

  it('puts the heat pump weather at the very end all year', async () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    for (const now of ['2026-12-17T10:00:00Z', '2026-07-15T10:00:00Z']) {
      vi.setSystemTime(new Date(now));
      mockApi();
      const { unmount } = render(<HomePage />);
      const card = await screen.findByRole('heading', { name: 'Wärmepumpen-Wetter' });
      const municipal = await screen.findByRole('heading', { name: 'Was macht die Stadt selbst?' });
      expect(municipal.compareDocumentPosition(card) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
      unmount();
    }
  });

  it('shows the city mix directly before the heat pump weather', async () => {
    mockApi();
    render(<HomePage />);

    const mix = await screen.findByRole('heading', { name: 'Strommix der Stadt' });
    const heatPump = await screen.findByRole('heading', { name: 'Wärmepumpen-Wetter' });
    expect(mix.compareDocumentPosition(heatPump) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });

  it('leaves the city mix out when it cannot be loaded', async () => {
    mockApi({}, ['/api/mix']);
    render(<HomePage />);

    await screen.findByRole('heading', { name: 'Wärmepumpen-Wetter' });
    expect(screen.queryByRole('heading', { name: 'Strommix der Stadt' })).toBeNull();
  });
});

describe('HomePage insights', () => {
  it('leaves out the orientation and funding cards without data or when their requests fail', async () => {
    const { eegExpiry, orientation, storageDetails } = await import('../test/fixtures');
    mockApi({
      '/api/eeg-expiry': { ...eegExpiry, years: [] },
      '/api/orientation': { ...orientation, totalKwp: 0, profile: null },
      '/api/storage': { ...storageDetails, years: [] },
    });
    const first = render(<HomePage />);
    expect(await screen.findByTestId('live-kw')).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Ausbau' })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Ausrichtung der Anlagen' })).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Ende der EEG-Förderung' })).not.toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Batteriespeicher im Detail' })).not.toBeInTheDocument();
    first.unmount();

    mockApi({}, ['/api/orientation']);
    render(<HomePage />);
    expect(await screen.findByRole('heading', { name: 'Ende der EEG-Förderung' })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Ausrichtung der Anlagen' })).not.toBeInTheDocument();
  });
});
