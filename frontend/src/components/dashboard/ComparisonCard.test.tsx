import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { comparison } from '../../test/fixtures';
import { ComparisonCard } from './ComparisonCard';

describe('ComparisonCard', () => {
  it('lists the areas by kWp per inhabitant, highest first', () => {
    render(<ComparisonCard data={comparison} />);

    expect(screen.getByRole('heading', { name: 'Sonnenstrom pro Kopf' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'So rechnen wir' })).toHaveAttribute('href', '/methodik#vergleich');
    const rows = within(screen.getByTestId('comparison-rows')).getAllByRole('listitem');
    expect(rows.map((row) => row.textContent)).toEqual([
      'Landkreis Augsburg2,13 kWp',
      'Schwabmünchen1,97 kWp',
      'Bobingen1,56 kWp',
      'Königsbrunn0,98 kWp',
    ]);
  });

  it('marks the own city by more than colour', () => {
    render(<ComparisonCard data={comparison} />);

    const list = within(screen.getByTestId('comparison-rows'));
    const rows = list.getAllByRole('listitem');
    expect(rows.filter((row) => row.getAttribute('aria-current') === 'true').map((row) => row.textContent)).toEqual([
      'Schwabmünchen1,97 kWp',
    ]);
    expect(list.getByText('Schwabmünchen')).toHaveClass('font-bold');
    expect(list.getByText('Landkreis Augsburg')).not.toHaveClass('font-bold');
  });

  it('draws the bars relative to the largest value', () => {
    render(<ComparisonCard data={comparison} />);

    const bars = screen.getAllByTestId('comparison-bar');
    expect(bars[0]).toHaveStyle({ width: '100%' });
    // 1.97 ÷ 2.13
    expect(bars[1]).toHaveStyle({ width: '92.48826291079813%' });
    expect(bars[1]).toHaveClass('bg-sun');
    expect(bars[0]).toHaveClass('bg-bar');
  });

  it('names the sources and both cut-off dates', () => {
    render(<ComparisonCard data={comparison} />);

    expect(screen.getByTestId('comparison-note')).toHaveTextContent(
      'Installierte Solarleistung laut Marktstammdatenregister (Stand 17.12.2026) je Einwohner (Stand 31.12.2025, Bayerisches Landesamt für Statistik). Der Landkreis enthält die drei Städte.',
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
