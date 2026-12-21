import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { comparison } from '../../test/fixtures';
import { ComparisonCard } from './ComparisonCard';

/** Acht Gemeinden A bis H mit fallendem Wert (2,00 bis 1,30), dazu der Landkreis; die eigene Stadt ist wählbar */
function manyAreas(own: string) {
  const towns = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'].map((name, index) => ({
    name,
    own: name === own,
    district: false,
    kwp: 1000,
    units: 10,
    population: 1000,
    kwpPerCapita: 2 - index / 10,
  }));

  return {
    ...comparison,
    areas: [...towns, { name: 'Landkreis', own: false, district: true, kwp: 5000, units: 50, population: 2000, kwpPerCapita: 2.5 }],
  };
}

function rowTexts(): (string | null)[] {
  return within(screen.getByTestId('comparison-rows'))
    .getAllByRole('listitem')
    .map((row) => row.textContent);
}

describe('ComparisonCard', () => {
  it('ranks the municipalities by kWp per inhabitant, highest first', () => {
    render(<ComparisonCard data={comparison} />);

    expect(screen.getByRole('heading', { name: 'Sonnenstrom pro Kopf' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'So rechnen wir' })).toHaveAttribute('href', '/methodik#vergleich');
    expect(rowTexts()).toEqual(['1.Schwabmünchen1,97 kWp', '2.Bobingen1,56 kWp', '3.Königsbrunn0,98 kWp']);
    expect(screen.queryByRole('button')).not.toBeInTheDocument();
  });

  it('sets the district apart as a reference without a rank', () => {
    render(<ComparisonCard data={comparison} />);

    const districts = screen.getByRole('list', { name: 'Zum Vergleich' });
    expect(within(districts).getAllByRole('listitem').map((row) => row.textContent)).toEqual(['Landkreis Augsburg2,13 kWp']);
  });

  it('shows the first six municipalities until it is opened', async () => {
    render(<ComparisonCard data={manyAreas('B')} />);

    expect(rowTexts()).toHaveLength(6);
    expect(rowTexts()[5]).toBe('6.F1,50 kWp');
    const toggle = screen.getByRole('button', { name: 'Alle 8 Gemeinden zeigen' });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
    expect(toggle).toHaveAttribute('aria-controls', 'comparison-rows');

    await userEvent.click(toggle);

    expect(rowTexts()).toHaveLength(8);
    expect(rowTexts()[7]).toBe('8.H1,30 kWp');
    const close = screen.getByRole('button', { name: 'Weniger zeigen' });
    expect(close).toHaveAttribute('aria-expanded', 'true');

    await userEvent.click(close);

    expect(rowTexts()).toHaveLength(6);
  });

  it('keeps the own city visible with its real rank when it is further down', () => {
    render(<ComparisonCard data={manyAreas('H')} />);

    expect(rowTexts()).toEqual(['1.A2,00 kWp', '2.B1,90 kWp', '3.C1,80 kWp', '4.D1,70 kWp', '5.E1,60 kWp', '8.H1,30 kWp']);
  });

  it('shows the first six when no area is the own one', () => {
    render(<ComparisonCard data={manyAreas('none')} />);

    expect(rowTexts()[5]).toBe('6.F1,50 kWp');
  });

  it('marks the own city by more than colour', () => {
    render(<ComparisonCard data={comparison} />);

    const list = within(screen.getByTestId('comparison-rows'));
    const rows = list.getAllByRole('listitem');
    expect(rows.filter((row) => row.getAttribute('aria-current') === 'true').map((row) => row.textContent)).toEqual([
      '1.Schwabmünchen1,97 kWp',
    ]);
    expect(list.getByText('Schwabmünchen')).toHaveClass('font-bold');
    expect(list.getByText('Bobingen')).not.toHaveClass('font-bold');
  });

  it('draws the bars relative to the largest value', () => {
    render(<ComparisonCard data={comparison} />);

    // Schwabmünchen, Bobingen, Königsbrunn, zuletzt der Landkreis mit dem größten Wert
    const bars = screen.getAllByTestId('comparison-bar');
    expect(bars[3]).toHaveStyle({ width: '100%' });
    // 1.97 ÷ 2.13
    expect(bars[0]).toHaveStyle({ width: '92.48826291079813%' });
    expect(bars[0]).toHaveClass('bg-sun');
    expect(bars[3]).toHaveClass('bg-bar');
  });

  it('names the sources and both cut-off dates', () => {
    render(<ComparisonCard data={comparison} />);

    expect(screen.getByTestId('comparison-note')).toHaveTextContent(
      'Installierte Solarleistung laut Marktstammdatenregister (Stand 17.12.2026) je Einwohner (Stand 31.12.2025, Bayerisches Landesamt für Statistik). Der Landkreis enthält alle genannten Gemeinden.',
    );
  });

  it('leaves out the register date before it is known', () => {
    render(<ComparisonCard data={{ ...comparison, importedAt: null }} />);

    expect(screen.getByTestId('comparison-note')).toHaveTextContent(
      'Installierte Solarleistung laut Marktstammdatenregister je Einwohner (Stand 31.12.2025, Bayerisches Landesamt für Statistik).',
    );
  });

  it('only mentions the district when it is part of the comparison', () => {
    render(<ComparisonCard data={{ ...comparison, areas: comparison.areas.filter((area) => area.name !== 'Landkreis Augsburg') }} />);

    expect(screen.getByTestId('comparison-note')).not.toHaveTextContent('Der Landkreis enthält');
    expect(screen.queryByTestId('comparison-districts')).not.toBeInTheDocument();
  });

  it('offers the numbers as a table', () => {
    render(<ComparisonCard data={comparison} />);

    const table = screen.getByRole('table', { name: 'Installierte Solarleistung je Einwohner' });
    expect(within(table).getAllByRole('columnheader').map((cell) => cell.textContent)).toEqual([
      'Gebiet',
      'kWp je Einwohner',
      'Solarleistung (kWp)',
      'Einwohner',
    ]);
    expect(within(table).getAllByRole('row')[2]).toHaveTextContent('Schwabmünchen1,9730.51215.512');
  });

  it('renders nothing for fewer than two areas', () => {
    const one = render(<ComparisonCard data={{ ...comparison, areas: comparison.areas.slice(0, 1) }} />);
    expect(one.container).toBeEmptyDOMElement();
    one.unmount();

    const none = render(<ComparisonCard data={{ ...comparison, areas: [] }} />);
    expect(none.container).toBeEmptyDOMElement();
  });

  it('survives areas without any capacity', () => {
    render(
      <ComparisonCard
        data={{ ...comparison, areas: comparison.areas.map((area) => ({ ...area, kwp: 0, kwpPerCapita: 0 })) }}
      />,
    );

    for (const bar of screen.getAllByTestId('comparison-bar')) {
      expect(bar).toHaveStyle({ width: '0%' });
    }
  });
});
