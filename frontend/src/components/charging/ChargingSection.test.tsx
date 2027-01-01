import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { ReactNode } from 'react';
import { describe, expect, it, vi } from 'vitest';
import { chargingStations, LIVE_FETCHED_AT } from '../../test/fixtures';
import { ChargingSection } from './ChargingSection';

vi.mock('react-leaflet', () => ({
  MapContainer: ({ children, scrollWheelZoom }: { children: ReactNode; scrollWheelZoom?: boolean }) => (
    <div data-testid="map" data-scroll-wheel-zoom={String(scrollWheelZoom ?? true)}>
      {children}
    </div>
  ),
  TileLayer: ({ url }: { url: string }) => <div data-testid="tiles" data-url={url} />,
  CircleMarker: ({ children, eventHandlers, pathOptions }: { children: ReactNode; eventHandlers: { click: () => void }; pathOptions: { color: string } }) => (
    <button type="button" data-testid="marker" data-ring={pathOptions.color} onClick={eventHandlers.click}>
      {children}
    </button>
  ),
  Popup: ({ children }: { children: ReactNode }) => <div data-testid="popup">{children}</div>,
}));

const FRESH = new Date(new Date(LIVE_FETCHED_AT).getTime() + 5 * 60_000);
const STALE = new Date(new Date(LIVE_FETCHED_AT).getTime() + 45 * 60_000);

const list = (): HTMLElement => screen.getByRole('list', { name: 'Liste der Ladestandorte' });

describe('ChargingSection', () => {
  it('shows map and list, served through the own tile proxy', async () => {
    render(<ChargingSection stations={chargingStations} />);

    expect(await screen.findByTestId('tiles')).toHaveAttribute('data-url', '/tiles/{z}/{x}/{y}.png');
    // Three register stations plus one location known only from the live data
    expect(screen.getAllByTestId('marker')).toHaveLength(4);
    expect(list().children).toHaveLength(4);
    expect(screen.getByText('4 Standorte mit 8 Ladepunkten')).toBeInTheDocument();
    expect(within(list()).getByText('600 kW, Schnell')).toBeInTheDocument();
    expect(within(list()).getAllByText('In Betrieb seit 01.07.2024')).toHaveLength(1);
    expect(within(list()).getByText(/1 Ladepunkt: AC Typ 2/)).toBeInTheDocument();
  });

  it('filters by charging type', async () => {
    render(<ChargingSection stations={chargingStations} />);
    await screen.findByTestId('map');

    await userEvent.click(screen.getByRole('button', { name: 'Schnell' }));
    expect(list().children).toHaveLength(1);
    expect(screen.getByRole('button', { name: 'Schnell' })).toHaveAttribute('aria-pressed', 'true');
    expect(window.location.search).toBe('?art=schnell');

    // Two register stations plus the location known only from the live data
    await userEvent.click(screen.getByRole('button', { name: 'Normal' }));
    expect(list().children).toHaveLength(3);
    expect(within(list()).getAllByText(/kW, Normal/)).toHaveLength(3);

    await userEvent.click(screen.getByRole('button', { name: 'Alle' }));
    expect(window.location.search).toBe('');
  });

  it('restores the filters from the address', async () => {
    window.history.replaceState(null, '', '/ladesaeulen?art=schnell&frei=1');
    render(<ChargingSection stations={chargingStations} now={FRESH} />);
    await screen.findByTestId('map');

    expect(screen.getByRole('button', { name: 'Schnell' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('button', { name: 'Jetzt frei' })).toHaveAttribute('aria-pressed', 'true');

    await userEvent.click(screen.getByRole('button', { name: 'Jetzt frei' }));
    expect(window.location.search).toBe('?art=schnell');
  });

  it('selects a station from the list or the map', async () => {
    render(<ChargingSection stations={chargingStations} />);
    await screen.findByTestId('map');

    const entries = within(list()).getAllByRole('button');
    await userEvent.click(entries[1] as HTMLElement);
    expect(entries[1]).toHaveAttribute('aria-pressed', 'true');

    await userEvent.click(screen.getAllByTestId('marker')[0] as HTMLElement);
    expect(entries[0]).toHaveAttribute('aria-pressed', 'true');
    expect(entries[1]).toHaveAttribute('aria-pressed', 'false');
  });

  it('shows the live status per charge point', () => {
    render(<ChargingSection stations={chargingStations} now={FRESH} />);
    expect(within(list()).getByText('frei seit 10:30 Uhr, 150 kW')).toBeInTheDocument();
    expect(within(list()).getByText('belegt seit 16.12., 150 kW')).toBeInTheDocument();
    expect(within(list()).getAllByText('Stand vor 5 Minuten').length).toBeGreaterThan(0);
    expect(within(list()).getAllByText('kein Live-Status')).toHaveLength(2);
    expect(within(list()).getByText('Standort nur aus den Live-Daten, Lage gerundet')).toBeInTheDocument();
    expect(within(list()).getByText('Lindenweg')).toBeInTheDocument();
  });

  it('filters to stations with a free charge point', async () => {
    render(<ChargingSection stations={chargingStations} now={FRESH} />);
    await userEvent.click(screen.getByRole('button', { name: 'Jetzt frei' }));
    expect(screen.getByRole('button', { name: 'Jetzt frei' })).toHaveAttribute('aria-pressed', 'true');
    expect(list().children).toHaveLength(1);
  });

  it('marks a stale live status and disables the filter', () => {
    render(<ChargingSection stations={chargingStations} now={STALE} />);
    expect(screen.getByText('Live-Status veraltet')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Jetzt frei' })).toBeDisabled();
    expect(screen.queryByText(/frei seit/)).not.toBeInTheDocument();
  });

  it('says when no live status exists yet', () => {
    render(<ChargingSection stations={{ ...chargingStations, liveSource: { name: 'MobiData BW', fetchedAt: null } }} now={FRESH} />);
    expect(screen.getByText('Live-Status derzeit nicht verfügbar')).toBeInTheDocument();
  });

  it('names coverage and source below the map', () => {
    render(<ChargingSection stations={chargingStations} now={FRESH} />);
    expect(screen.getByText(/Live-Status für 3 von 8 Ladepunkten\. Quelle: MobiData BW\./)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Wie der Live-Status entsteht' })).toHaveAttribute('href', '/methodik#ladesaeulen');
  });

  it('colours the marker ring by live status and greys it out when stale', async () => {
    const rings = async (now: Date): Promise<(string | null)[]> => {
      const { unmount } = render(<ChargingSection stations={chargingStations} now={now} />);
      const result = (await screen.findAllByTestId('marker')).map((marker) => marker.getAttribute('data-ring'));
      unmount();
      return result;
    };
    // Free point, two stations without live data, the live-only location out of service
    expect(await rings(FRESH)).toEqual(['#5e8a1a', '#ffffff', '#ffffff', '#4a5570']);
    expect(await rings(STALE)).toEqual(['#4a5570', '#ffffff', '#ffffff', '#4a5570']);
  });

  it('treats a single station without a recent fetch as stale', async () => {
    // The cron still runs, but this station has not been in the answer for two hours
    const [first, ...rest] = chargingStations.features;
    if (!first?.properties.live) throw new Error('fixture needs live data on the first station');
    const old = new Date(new Date(LIVE_FETCHED_AT).getTime() - 2 * 3600_000).toISOString();
    const stations = {
      ...chargingStations,
      features: [{ ...first, properties: { ...first.properties, live: { ...first.properties.live, fetchedAt: old } } }, ...rest],
    };
    render(<ChargingSection stations={stations} now={FRESH} />);

    expect((await screen.findAllByTestId('marker'))[0]).toHaveAttribute('data-ring', '#4a5570');
    expect(within(list()).getByText('Live-Status veraltet')).toBeInTheDocument();
    expect(within(list()).queryByText(/frei seit/)).not.toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: 'Jetzt frei' }));
    expect(list().children).toHaveLength(0);
  });

  it('zooms with the mouse wheel like the plant map', async () => {
    render(<ChargingSection stations={chargingStations} now={FRESH} />);
    expect(await screen.findByTestId('map')).toHaveAttribute('data-scroll-wheel-zoom', 'true');
  });

  it('keeps block elements out of the list buttons', async () => {
    render(<ChargingSection stations={chargingStations} now={FRESH} />);
    await screen.findByTestId('map');

    const entries = within(list()).getAllByRole('button');
    expect(entries).toHaveLength(4);
    entries.forEach((entry, index) => {
      expect(entry.querySelector('p, ul, div, li')).toBeNull();
      expect(entry).toHaveAccessibleName(new RegExp(chargingStations.features[index]?.properties.operator ?? 'missing'));
    });
    // Operator once per entry: in the button, not again in the details
    const first = chargingStations.features[0]?.properties.operator ?? 'missing';
    const sameOperator = chargingStations.features.filter((station) => station.properties.operator === first).length;
    expect(within(list()).getAllByText(first)).toHaveLength(sameOperator);
  });

  it('says so when a live-only location has no street', () => {
    const stations = {
      ...chargingStations,
      features: chargingStations.features.map((station) =>
        station.properties.origin === 'live' ? { ...station, properties: { ...station.properties, street: '' } } : station,
      ),
    };
    render(<ChargingSection stations={stations} now={FRESH} />);

    expect(within(list()).getByText('ohne Straßenangabe')).toBeInTheDocument();
  });

  it('shows the average use of a register station, never of a live-only location', () => {
    const usage = {
      '900002': { occupancy: 0.21, availability: 0.88, busiestHour: 17 },
      'live-L2': { occupancy: 0.5, availability: 1, busiestHour: 9 },
    };
    render(<ChargingSection stations={chargingStations} usage={usage} now={FRESH} />);

    expect(within(list()).getByText('Im Schnitt zu 21 % belegt, am vollsten gegen 17 Uhr')).toBeInTheDocument();
    expect(within(list()).getByText('an 88 % der Zeit betriebsbereit')).toBeInTheDocument();
    expect(within(list()).getAllByText(/Im Schnitt zu/)).toHaveLength(1);
  });

  it('shows the ad hoc price once per station, also while the live status is stale', () => {
    const { unmount } = render(<ChargingSection stations={chargingStations} now={FRESH} />);
    expect(within(list()).getAllByText('Ad-hoc: 0,79 €/kWh (0,66 € netto + 19 % MwSt.)')).toHaveLength(1);
    expect(within(list()).getByText('Stand 18.11.2026, Quelle: MobiData BW, ohne Gewähr')).toBeInTheDocument();
    unmount();

    render(<ChargingSection stations={chargingStations} now={STALE} />);
    expect(within(list()).getByText('Ad-hoc: 0,79 €/kWh (0,66 € netto + 19 % MwSt.)')).toBeInTheDocument();
  });
});
