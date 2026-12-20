import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { hydro } from '../../test/fixtures';
import { HydroCard } from './HydroCard';

describe('HydroCard', () => {
  it('shows the estimated power, the share of consumption and the time of the gauges', () => {
    render(<HydroCard data={hydro} />);

    expect(screen.getByRole('heading', { name: 'Wasserkraft jetzt' })).toBeInTheDocument();
    expect(screen.getByText('1.840 kW')).toBeInTheDocument();
    expect(screen.getByText(/rund 21 % des geschätzten Verbrauchs/)).toBeInTheDocument();
    expect(screen.getByText(/6 Anlagen mit zusammen 2\.760 kW/)).toBeInTheDocument();
    expect(screen.getByText(/Stand 11:45 Uhr/)).toBeInTheDocument();
    expect(screen.getByText(/Wertach 8,33 m³\/s, Singold 0,86 m³\/s/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Schätzung aus Abflusspegeln' })).toHaveAttribute('href', '/methodik#wasserkraft');
  });

  it('uses the singular for exactly one unit', () => {
    render(<HydroCard data={{ ...hydro, units: 1 }} />);

    expect(screen.getByText(/1 Anlage mit zusammen/)).toBeInTheDocument();
  });

  it('says so when the gauge data is too old', () => {
    render(<HydroCard data={{ ...hydro, nowKw: null, shareOfCapacity: null, consumptionShare: null }} />);

    expect(screen.getByRole('heading', { name: 'Wasserkraft jetzt' })).toBeInTheDocument();
    expect(screen.getByText('keine aktuellen Daten')).toBeInTheDocument();
    expect(screen.queryByText(/kW/)).not.toBeInTheDocument();
    expect(screen.getByText(/Letzter Pegelwert: .*11:45 Uhr/)).toBeInTheDocument();
  });

  it('says so when no gauge value has ever arrived', () => {
    render(<HydroCard data={{ ...hydro, nowKw: null, shareOfCapacity: null, consumptionShare: null, asOf: null }} />);

    expect(screen.getByText('keine aktuellen Daten')).toBeInTheDocument();
    expect(screen.queryByText(/Letzter Pegelwert/)).not.toBeInTheDocument();
  });

  it('renders nothing while the estimate is not calibrated', () => {
    const { container } = render(<HydroCard data={{ ...hydro, calibrated: false, nowKw: null }} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('renders nothing without any assigned unit', () => {
    const { container } = render(<HydroCard data={{ ...hydro, units: 0, capacityKw: 0, nowKw: null }} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('leaves out the consumption sentence when the share is unknown', () => {
    render(<HydroCard data={{ ...hydro, consumptionShare: null }} />);
    expect(screen.getByText('1.840 kW')).toBeInTheDocument();
    expect(screen.queryByText(/des geschätzten Verbrauchs/)).not.toBeInTheDocument();
  });
});
