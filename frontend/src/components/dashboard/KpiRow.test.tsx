import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { summary } from '../../test/fixtures';
import { KpiRow, placeholderKpis, SUMMARY_KPI_LABELS, summaryKpis } from './KpiRow';

describe('KpiRow', () => {
  it('shows installed capacity, units and storage with this year’s additions', () => {
    render(<KpiRow kpis={summaryKpis(summary)} />);

    expect(screen.getByText('25,1 MWp')).toBeInTheDocument();
    expect(screen.getByText('+2,4 MWp in 2026')).toBeInTheDocument();
    expect(screen.getByText('2.045')).toBeInTheDocument();
    expect(screen.getByText('26,0 MWh')).toBeInTheDocument();
    expect(screen.getByText('Öffentliche Ladepunkte')).toBeInTheDocument();
    expect(screen.getByText('+2 in 2026, davon 4 schnell')).toBeInTheDocument();
  });

  it('keeps the same tiles with a dash while the figures load, so nothing below moves later', () => {
    render(<KpiRow kpis={placeholderKpis(SUMMARY_KPI_LABELS)} />);

    expect(screen.getAllByRole('term').map((term) => term.textContent)).toEqual(summaryKpis(summary).map((kpi) => kpi.label));
    expect(screen.getAllByText('–')).toHaveLength(4);
  });

  it('leaves out the second line where a tile never has one', () => {
    render(<KpiRow kpis={placeholderKpis(['Standorte', 'Schnellladepunkte'], ['Standorte'])} />);

    expect(screen.getByText('Standorte').parentElement?.querySelectorAll('dd')).toHaveLength(1);
    expect(screen.getByText('Schnellladepunkte').parentElement?.querySelectorAll('dd')).toHaveLength(2);
  });
});
