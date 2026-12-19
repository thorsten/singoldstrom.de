import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { Municipal } from '../../api/types';
import { MunicipalSection } from './MunicipalSection';

const DATA: Municipal = {
  units: [
    { name: 'PV Grundschule', kwp: 49.5, commissionedYear: 2012, estimatedAnnualKwh: 47_030 },
    { name: null, kwp: 10, commissionedYear: null, estimatedAnnualKwh: 9500 },
  ],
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

  it('renders nothing without units', () => {
    const { container } = render(
      <MunicipalSection data={{ ...DATA, units: [], totals: { count: 0, kwp: 0, estimatedAnnualKwh: 0 } }} />,
    );
    expect(container).toBeEmptyDOMElement();
  });
});
