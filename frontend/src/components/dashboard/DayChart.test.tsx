import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { generation, gridForecast } from '../../test/fixtures';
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

  it('looks as before without a forecast for Germany', () => {
    render(<DayChart generation={generation} />);

    expect(screen.queryByRole('button', { name: /Deutschland/ })).not.toBeInTheDocument();
    expect(screen.queryByText(/Prognose für Deutschland/)).not.toBeInTheDocument();
    expect(screen.getByRole('table').querySelectorAll('thead th')).toHaveLength(4);
    expect(screen.getByRole('img').getAttribute('aria-label')).not.toMatch(/Deutschland/);
  });

  it('offers both German series as switches and names them in label, note and table', () => {
    render(<DayChart generation={generation} forecast={gridForecast} />);

    expect(screen.getByRole('button', { name: 'Solar Deutschland' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('button', { name: 'Last Deutschland' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByText(/Dünne Linien: Prognose für Deutschland, jeweils im Verhältnis zur eigenen Tagesspitze\. Quelle: Energy-Charts\./)).toBeInTheDocument();
    expect(screen.getByRole('img', { name: /Dazu die Prognose für Solarstrom und Last in Deutschland/ })).toBeInTheDocument();
    const head = [...screen.getByRole('table').querySelectorAll('thead th')].map((cell) => cell.textContent);
    expect(head).toEqual([
      'Uhrzeit',
      'Heute (kW)',
      'Prognose (kW)',
      'Gestern (kW)',
      'Solar Deutschland (% der Tagesspitze)',
      'Last Deutschland (% der Tagesspitze)',
    ]);
    // 12:00: Solar an der Tagesspitze, Last bei 53.333 von 60.000 MW
    const noon = [...screen.getAllByRole('row')].find((row) => row.textContent?.startsWith('12:00'));
    expect(noon).toHaveTextContent(/100 %89 %$/);
  });

  it('switches a series off and on again', async () => {
    render(<DayChart generation={generation} forecast={gridForecast} />);
    const load = screen.getByRole('button', { name: 'Last Deutschland' });

    await userEvent.click(load);

    expect(load).toHaveAttribute('aria-pressed', 'false');
    expect(screen.getByRole('button', { name: 'Solar Deutschland' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('table').querySelectorAll('thead th')).toHaveLength(5);
    expect(screen.getByRole('img').getAttribute('aria-label')).toMatch(/Prognose für Solarstrom in Deutschland/);
    expect(screen.getByRole('img').getAttribute('aria-label')).not.toMatch(/Last/);

    await userEvent.click(load);
    expect(load).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('table').querySelectorAll('thead th')).toHaveLength(6);
  });

  it('offers only the series that has values', () => {
    const night = { ...gridForecast, points: gridForecast.points.map((point) => ({ ...point, solarMw: 0 })) };
    render(<DayChart generation={generation} forecast={night} />);

    expect(screen.queryByRole('button', { name: 'Solar Deutschland' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Last Deutschland' })).toBeInTheDocument();
    expect(screen.getByText(/Dünne Linie: Prognose für Deutschland/)).toBeInTheDocument();
  });

  it('names the German values in the tooltip as share of the day peak', () => {
    render(
      <DayChartTooltip
        active
        label="12:00"
        payload={[
          { dataKey: 'today', value: 8412 },
          { dataKey: 'germanySolar', value: 0.82 },
          { dataKey: 'germanyLoad', value: 0.911 },
        ]}
      />,
    );

    expect(screen.getByText('Solar Deutschland: 82 % der Tagesspitze')).toBeInTheDocument();
    expect(screen.getByText('Last Deutschland: 91 % der Tagesspitze')).toBeInTheDocument();
  });
});
