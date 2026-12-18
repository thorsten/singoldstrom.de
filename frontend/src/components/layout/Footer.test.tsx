import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Footer } from './Footer';

describe('Footer', () => {
  it('shows the data status when given', () => {
    render(<Footer dataStatus="MaStR-Stand: 14.12.2026" />);
    expect(screen.getByTestId('data-status')).toHaveTextContent('MaStR-Stand: 14.12.2026');
  });

  it('lists all sources', () => {
    render(<Footer />);
    for (const source of ['Marktstammdatenregister', 'Ladesäulenregister', 'Open-Meteo.com', 'EUMETSAT LSA SAF', 'Energienutzungsplan Lech-Wertach', 'BDEW']) {
      expect(screen.getByRole('link', { name: source })).toBeInTheDocument();
    }
    expect(screen.queryByTestId('data-status')).not.toBeInTheDocument();
  });

  it('names the sources of prices and renewable share', () => {
    render(<Footer />);
    expect(screen.getByRole('link', { name: 'Energy-Charts' })).toHaveAttribute('href', 'https://www.energy-charts.info');
    expect(screen.getByText(/SMARD\.de/)).toBeInTheDocument();
  });
});
