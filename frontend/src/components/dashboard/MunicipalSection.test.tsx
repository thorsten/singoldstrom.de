import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { Municipal } from '../../api/types';
import { MunicipalSection } from './MunicipalSection';

const DATA: Municipal = {
  units: [
    { name: 'PV Grundschule', kwp: 49.5, commissionedYear: 2012, estimatedAnnualKwh: 47_030 },
    { name: null, kwp: 10, commissionedYear: null, estimatedAnnualKwh: 9500 },
  ],
  generationUnits: [],
  totals: { count: 2, kwp: 59.5, estimatedAnnualKwh: 56_530 },
  specificYieldKwhPerKwp: 950,
  specificYieldSource: 'config',
};

describe('MunicipalSection', () => {
  it('lists the units with fallback names and a total', () => {
    render(<MunicipalSection data={DATA} />);

    expect(screen.getByRole('heading', { name: 'Was macht die Stadt selbst?' })).toBeInTheDocument();
    const rows = screen.getAllByRole('row');
    expect(within(rows[1] as HTMLElement).getByText('PV Grundschule')).toBeInTheDocument();
    expect(rows[1]).toHaveTextContent('2012');
    expect(rows[1]).toHaveTextContent('47,0 MWh');
    expect(within(rows[2] as HTMLElement).getByText('Anlage 2')).toBeInTheDocument();
    expect(rows[2]).toHaveTextContent('–');
    expect(rows[3]).toHaveTextContent('Summe');
    expect(rows[3]).toHaveTextContent('60 kWp');
    expect(screen.getByText(/950 kWh je kWp/)).toBeInTheDocument();
  });

  it('lists the combined heat and power units of the city with their energy carrier', () => {
    render(
      <MunicipalSection
        data={{
          ...DATA,
          generationUnits: [
            { name: 'BHKW Kläranlage', kw: 50, commissionedYear: 2020, fuel: 'Klärgas', renewable: true },
            { name: 'BHKW Hallenbad', kw: 49.2, commissionedYear: 2026, fuel: 'Erdgas', renewable: false },
            { name: null, kw: 100, commissionedYear: null, fuel: 'Erdgas', renewable: false },
          ],
        }}
      />,
    );

    expect(screen.getByRole('heading', { name: 'Kraft-Wärme-Kopplung' })).toBeInTheDocument();
    const rows = within(screen.getAllByRole('table')[1] as HTMLElement).getAllByRole('row');
    expect(rows).toHaveLength(4);
    expect(rows[1]).toHaveTextContent('BHKW KläranlageKlärgas (erneuerbar)50 kW2020');
    expect(rows[2]).toHaveTextContent('BHKW HallenbadErdgas (nicht erneuerbar)49 kW2026');
    expect(rows[3]).toHaveTextContent('Anlage 3Erdgas (nicht erneuerbar)100 kW–');
    expect(screen.getByText(/entscheidet ihr\s+Energieträger laut Marktstammdatenregister/)).toBeInTheDocument();
  });

  it('shows the combined heat and power units even without solar units', () => {
    render(
      <MunicipalSection
        data={{
          ...DATA,
          units: [],
          totals: { count: 0, kwp: 0, estimatedAnnualKwh: 0 },
          generationUnits: [{ name: 'BHKW Freibad', kw: 100, commissionedYear: 2019, fuel: 'Erdgas', renewable: false }],
        }}
      />,
    );

    expect(screen.getByRole('heading', { name: 'Was macht die Stadt selbst?' })).toBeInTheDocument();
    expect(screen.getAllByRole('table')).toHaveLength(1);
    expect(screen.queryByText(/kWh je kWp/)).toBeNull();
    expect(screen.getByText('BHKW Freibad')).toBeInTheDocument();
  });

  it('renders nothing without units', () => {
    const { container } = render(
      <MunicipalSection data={{ ...DATA, units: [], totals: { count: 0, kwp: 0, estimatedAnnualKwh: 0 } }} />,
    );
    expect(container).toBeEmptyDOMElement();
  });
});
