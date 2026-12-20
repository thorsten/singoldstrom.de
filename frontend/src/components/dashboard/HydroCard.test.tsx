import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { hydro } from '../../test/fixtures';
import { HydroCard } from './HydroCard';

describe('HydroCard', () => {
  it('shows the installed capacity, the annual yield and its share of consumption', () => {
    render(<HydroCard data={hydro} />);

    expect(screen.getByRole('heading', { name: 'Wasserkraft' })).toBeInTheDocument();
    expect(screen.getByText('2.760 kW')).toBeInTheDocument();
    expect(screen.getByText(/installierte Leistung in 6 Anlagen/)).toBeInTheDocument();
    expect(screen.getByText('11.404 MWh')).toBeInTheDocument();
    expect(screen.getByText(/etwa 15 % des Stromverbrauchs der Stadt/)).toBeInTheDocument();
    expect(screen.getByText(/gerechnet mit 4\.132 Volllaststunden/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'So rechnen wir' })).toHaveAttribute('href', '/methodik#wasserkraft');
  });

  it('claims no current output', () => {
    render(<HydroCard data={hydro} />);

    expect(screen.queryByText(/jetzt/)).not.toBeInTheDocument();
    expect(screen.queryByText(/Abfluss|Pegel/)).not.toBeInTheDocument();
    expect(screen.getByText(/Wie viel die Wasserkraft gerade liefert,\s+wissen wir nicht/)).toBeInTheDocument();
  });

  it('uses the singular for exactly one unit', () => {
    render(<HydroCard data={{ ...hydro, units: 1 }} />);

    expect(screen.getByText(/installierte Leistung in 1 Anlage\./)).toBeInTheDocument();
  });

  it('leaves out the share without a consumption figure', () => {
    render(<HydroCard data={{ ...hydro, consumptionShare: null }} />);

    expect(screen.queryByText(/des Stromverbrauchs/)).not.toBeInTheDocument();
  });

  it('renders nothing without units', () => {
    const { container } = render(<HydroCard data={{ ...hydro, units: 0, capacityKw: 0, annualMwh: 0 }} />);

    expect(container).toBeEmptyDOMElement();
  });

  it('names the avoided CO₂ of a year as an estimate', () => {
    render(<HydroCard data={hydro} />);

    expect(screen.getByTestId('hydro-co2')).toHaveTextContent('vermeidet rund 3.923 t CO₂ im Jahr (geschätzt)');
  });

  it('shows no CO₂ without an emission factor', () => {
    render(<HydroCard data={{ ...hydro, co2Tonnes: null }} />);

    expect(screen.queryByTestId('hydro-co2')).not.toBeInTheDocument();
    expect(screen.queryByText(/CO₂/)).not.toBeInTheDocument();
  });
});
