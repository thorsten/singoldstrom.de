import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { mockApi, scenario, scenarioWithoutHydro, scenarioWithoutWind } from '../test/fixtures';

describe('ScenarioPage', () => {
  it('starts with today and reacts to the presets', async () => {
    mockApi();
    render(<App path="/szenario" />);

    expect(document.title).toBe('Gedankenspiel: mehr Sonne, mehr Speicher – SingoldStrom');
    expect(await screen.findByRole('heading', { name: 'Regler' })).toBeInTheDocument();
    expect(screen.getByText(/Das ist keine Prognose/)).toBeInTheDocument();
    const covered = screen.getByTestId('scenario-covered');
    const before = covered.textContent;
    expect(before).toBe(screen.getByTestId('today-covered').textContent);

    await userEvent.click(screen.getByRole('button', { name: 'Doppelt so viel PV' }));
    expect(screen.getByLabelText(/Zusätzliche PV/)).toHaveValue('100');
    expect(screen.getByTestId('scenario-covered').textContent).not.toBe(before);

    await userEvent.click(screen.getByRole('button', { name: 'Jede Anlage mit Speicher' }));
    // (2045 − 898) × 26.000 kWh ÷ 898 ≈ 33 MWh extra
    expect(screen.getByLabelText(/Zusätzlicher Speicher/)).toHaveValue('33');
    expect(screen.getByLabelText(/Zusätzliche PV/)).toHaveValue('0');

    await userEvent.click(screen.getByRole('button', { name: 'Heute' }));
    expect(screen.getByTestId('scenario-covered').textContent).toBe(before);
    expect(screen.getByText(/ein gemeinsamer Speicher/)).toBeInTheDocument();
    expect(screen.getByRole('table', { name: /Deckung je Monat/ })).toBeInTheDocument();
  });

  it('counts hydropower as a constant band and says so', async () => {
    mockApi();
    render(<App path="/szenario" />);

    // 1.301,9 kW × 48 h = 62,5 MWh
    const line = await screen.findByTestId('scenario-hydro');
    expect(line).toHaveTextContent('Wasserkraft: 62 MWh');
    expect(line).toHaveTextContent('Wasserkraft ist als gleichmäßiges Band eingerechnet. In Wirklichkeit schwankt sie mit dem Abfluss.');
    expect(screen.getByText(/4\.132 Volllaststunden/)).toBeInTheDocument();
    expect(screen.queryByLabelText(/Wasserkraft/)).not.toBeInTheDocument();
  });

  it('covers more with hydropower than without', async () => {
    mockApi();
    const withHydro = render(<App path="/szenario" />);
    const covered = (await screen.findByTestId('today-covered')).textContent;
    withHydro.unmount();

    mockApi({ '/api/scenario': scenarioWithoutHydro });
    render(<App path="/szenario" />);
    const without = (await screen.findByTestId('today-covered')).textContent;

    expect(scenario.current.hydroKw).toBeGreaterThan(0);
    expect(without).not.toBe(covered);
    expect(screen.queryByTestId('scenario-hydro')).not.toBeInTheDocument();
    expect(screen.queryByText(/gleichmäßiges Band/)).not.toBeInTheDocument();
  });

  it('adds imagined wind turbines and says that there are none today', async () => {
    mockApi();
    render(<App path="/szenario" />);

    const slider = await screen.findByLabelText(/Windräder/);
    expect(slider).toHaveValue('0');
    expect(slider).toHaveAttribute('max', '5');
    expect(screen.getByText(/In Schwabmünchen steht kein Windrad/)).toBeInTheDocument();
    expect(screen.getByText(/ob und wo eines gebaut werden dürfte/)).toBeInTheDocument();
    expect(screen.queryByTestId('scenario-wind-yield')).not.toBeInTheDocument();
    const before = screen.getByTestId('scenario-covered').textContent;

    fireEvent.change(slider, { target: { value: '2' } });

    expect(screen.getByText('Windräder: 2 (11 MW)')).toBeInTheDocument();
    expect(screen.getByTestId('scenario-covered').textContent).not.toBe(before);
    // 2 × 5.500 kW × 0,3 × 48 h = 158,4 MWh
    expect(screen.getByTestId('scenario-wind-yield')).toHaveTextContent('158 MWh');
    // 48 Stunden × 0,3
    expect(screen.getByText(/allgemeinen Kennlinie einer Schwachwindanlage/)).toHaveTextContent('rund 14 Volllaststunden');
  });

  it('has a preset for one wind turbine and resets it with today', async () => {
    mockApi();
    render(<App path="/szenario" />);
    const slider = await screen.findByLabelText(/Windräder/);
    const before = screen.getByTestId('scenario-covered').textContent;

    await userEvent.click(screen.getByRole('button', { name: 'Ein Windrad' }));
    expect(slider).toHaveValue('1');
    expect(screen.getByLabelText(/Zusätzliche PV/)).toHaveValue('0');
    expect(screen.getByText('Windräder: 1 (5,5 MW)')).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Heute' }));
    expect(slider).toHaveValue('0');
    expect(screen.getByTestId('scenario-covered').textContent).toBe(before);
  });

  it('shows no wind slider when the weather year has no wind', async () => {
    mockApi({ '/api/scenario': scenarioWithoutWind });
    render(<App path="/szenario" />);

    expect(await screen.findByLabelText(/Zusätzliche PV/)).toBeInTheDocument();
    expect(screen.queryByLabelText(/Windräder/)).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Ein Windrad' })).not.toBeInTheDocument();
    expect(screen.queryByText(/In Schwabmünchen steht kein Windrad/)).not.toBeInTheDocument();
  });

  it('says honestly when the reference year is not set up yet', async () => {
    const fetchMock = mockApi();
    fetchMock.mockImplementation(() => Promise.resolve(new Response('{"error":"missing"}', { status: 503 })));
    render(<App path="/szenario" />);

    expect(await screen.findByText(/Das Gedankenspiel ist noch nicht eingerichtet/)).toBeInTheDocument();
  });

  it('explains other errors as temporary', async () => {
    mockApi({}, ['/api/scenario']);
    render(<App path="/szenario" />);

    expect(await screen.findByText(/Das Gedankenspiel ist gerade nicht verfügbar/)).toBeInTheDocument();
  });
});
