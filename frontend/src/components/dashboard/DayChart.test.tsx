import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { generation } from '../../test/fixtures';
import { DayChart, DayChartTooltip } from './DayChart';

describe('DayChart', () => {
  it('describes the chart and offers a table', () => {
    render(<DayChart generation={generation} />);

    expect(screen.getByRole('img', { name: /Spitze 9\.000 kW/ })).toBeInTheDocument();
    expect(screen.getByRole('table', { name: 'Geschätzte Leistung zur vollen Stunde' })).toBeInTheDocument();
    expect(screen.getAllByRole('row')).toHaveLength(25);
    expect(screen.getByText('Prognose')).toBeInTheDocument();
  });

  it('renders tooltip content', () => {
    const { rerender } = render(
      <DayChartTooltip
        active
        label="12:00"
        payload={[
          { dataKey: 'today', value: 8412 },
          { dataKey: 'yesterday', value: 2900 },
        ]}
      />,
    );
    expect(screen.getByText('12:00 Uhr')).toBeInTheDocument();
    expect(screen.getByText('Heute: 8.412 kW')).toBeInTheDocument();
    expect(screen.getByText('Gestern: 2.900 kW')).toBeInTheDocument();

    rerender(<DayChartTooltip active label="14:00" payload={[{ dataKey: 'forecast', value: 5000 }]} />);
    expect(screen.getByText('Prognose: 5.000 kW')).toBeInTheDocument();

    rerender(<DayChartTooltip active={false} payload={[]} />);
    expect(screen.queryByText(/Uhr/)).not.toBeInTheDocument();
  });

  it('adds hydropower to the legend, the label and the table when points are given', () => {
    render(<DayChart generation={generation} hydro={[{ time: '2026-12-17T12:00:00+01:00', kw: 1840 }]} />);

    expect(screen.getByText('Wasserkraft')).toBeInTheDocument();
    expect(screen.getByRole('img').getAttribute('aria-label')).toContain('Wasserkraft zuletzt 1.840 kW');
    expect(screen.getByRole('columnheader', { name: 'Wasserkraft (kW)' })).toBeInTheDocument();
  });

  it('shows no trace of hydropower without points', () => {
    render(<DayChart generation={generation} />);

    expect(screen.queryByText('Wasserkraft')).not.toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'Wasserkraft (kW)' })).not.toBeInTheDocument();
    expect(screen.getByRole('img').getAttribute('aria-label')).not.toContain('Wasserkraft');
  });

  it('names hydropower in the tooltip', () => {
    render(<DayChartTooltip active label="03:00" payload={[{ dataKey: 'hydro', value: 2100 }]} />);

    expect(screen.getByText('Wasserkraft: 2.100 kW')).toBeInTheDocument();
  });
});
