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
});
