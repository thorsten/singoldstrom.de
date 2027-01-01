import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { storageDetails } from '../../test/fixtures';
import { StorageCard } from './StorageCard';

describe('StorageCard', () => {
  it('shows the ratio of the latest year, the totals, the chart and a table per year', () => {
    render(<StorageCard data={storageDetails} />);

    expect(screen.getByRole('heading', { name: 'Batteriespeicher im Detail' })).toBeInTheDocument();
    expect(screen.getByText('80')).toBeInTheDocument();
    expect(screen.getByText('neue Speicher je 100 neue Solaranlagen im Jahr 2026: 163 Speicher, 205 Anlagen')).toBeInTheDocument();
    expect(screen.getByText('9,5 kWh')).toBeInTheDocument();
    expect(screen.getByText('0,21 kWh')).toBeInTheDocument();
    expect(screen.getByText('5.120 kW')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Neue Speicher je 100 neue Solaranlagen pro Jahr, 2021 bis 2026' })).toBeInTheDocument();
    expect(screen.getByText(/nicht der Anteil der\s+Anlagen mit Speicher/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'So rechnen wir' })).toHaveAttribute('href', '/methodik#speicher');
    const table = screen.getByRole('table', { name: 'Neue Batteriespeicher und neue Solaranlagen je Jahr' });
    expect(table).toHaveTextContent('202616320579,510,8 kWh');
    // Ein einzelner Speicher: keine Größe; ohne neue Solaranlage kein Verhältnis
    expect(table).toHaveTextContent('202110––');
  });

  it('leaves out the headline without any ratio and marks hidden totals', () => {
    render(
      <StorageCard
        data={{
          ...storageDetails,
          medianKwh: null,
          kwhPerKwp: null,
          years: [{ year: 2026, added: 1, medianKwh: null, addedPvUnits: 0, perHundredPvUnits: null }],
        }}
      />,
    );

    expect(screen.queryByText(/im Jahr 2026:/)).not.toBeInTheDocument();
    expect(screen.getAllByText('–').length).toBeGreaterThanOrEqual(2);
  });

  it('renders nothing without storage', () => {
    const { container } = render(<StorageCard data={{ ...storageDetails, years: [] }} />);
    expect(container).toBeEmptyDOMElement();
  });
});
