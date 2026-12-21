import { act, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { mockApi } from '../test/fixtures';
import { ChargingPage } from './ChargingPage';

vi.mock('../components/charging/StationMap', () => ({ default: () => <div data-testid="map" /> }));

describe('ChargingPage', () => {
  it('shows key figures, map and list', async () => {
    mockApi();
    render(<ChargingPage />);

    expect(screen.getByRole('heading', { level: 1, name: 'Ladesäulen in Schwabmünchen' })).toBeInTheDocument();
    const figures = await screen.findByRole('region', { name: 'Kennzahlen' });
    expect(within(figures).getByText('Standorte').nextElementSibling).toHaveTextContent('3');
    expect(within(figures).getByText('Ladepunkte').nextElementSibling).toHaveTextContent('7');
    expect(within(figures).getByText('Schnellladepunkte').nextElementSibling).toHaveTextContent('4');
    expect(within(figures).getByText('57 % aller Ladepunkte')).toBeInTheDocument();
    expect(await screen.findByTestId('map')).toBeInTheDocument();
    expect(screen.getByRole('list', { name: 'Liste der Ladestandorte' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Beste Zeit für Strom' })).toHaveAttribute('href', '/#beste-zeit');
    expect(await screen.findByText('8,2 % der Pkw in Schwabmünchen fahren elektrisch, Anfang 2023 waren es 3,7 %.')).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Ladepunkte im Zeitverlauf' })).toBeInTheDocument();
  });

  it('shows loading and error states', async () => {
    mockApi({}, ['/api/charging-stations']);
    render(<ChargingPage />);

    expect(screen.getByRole('status')).toBeInTheDocument();
    // Die Kennzahlen stehen von Anfang an als Platzhalter, damit Karte und Liste nicht nach unten rutschen
    const figures = screen.getByRole('region', { name: 'Kennzahlen' });
    expect(within(figures).getByText('Standorte').nextElementSibling).toHaveTextContent('–');
    expect(await screen.findByText('Ladesäulen konnte nicht geladen werden.')).toBeInTheDocument();
    expect(within(figures).getAllByText('–')).toHaveLength(3);
  });

  it('reloads the charging stations every five minutes so an open tab does not keep an old live status', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const fetchMock = mockApi();
    render(<ChargingPage />);
    await screen.findByTestId('map');
    const stationCalls = (): number => fetchMock.mock.calls.filter(([url]) => String(url).startsWith('/api/charging-stations')).length;
    expect(stationCalls()).toBe(1);

    await act(async () => {
      await vi.advanceTimersByTimeAsync(5 * 60 * 1000);
    });
    expect(stationCalls()).toBe(2);
    vi.useRealTimers();
  });

  it('shows the utilisation card', async () => {
    mockApi();
    render(<ChargingPage />);

    expect(await screen.findByRole('heading', { name: 'Auslastung' })).toBeInTheDocument();
    expect(await screen.findByText('Im Schnitt zu 21 % belegt, am vollsten gegen 17 Uhr')).toBeInTheDocument();
  });

  it('keeps map and list when the utilisation cannot be loaded', async () => {
    mockApi({}, ['/api/charging-usage']);
    render(<ChargingPage />);

    expect(await screen.findByRole('list', { name: 'Liste der Ladestandorte' })).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Ladepunkte im Zeitverlauf' })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Auslastung' })).not.toBeInTheDocument();
    expect(screen.queryByText(/konnte nicht geladen werden/)).not.toBeInTheDocument();
  });
});
