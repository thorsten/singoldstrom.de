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

  it('links the licences and marks the register data as changed', () => {
    render(<Footer />);
    expect(screen.getByRole('link', { name: 'dl-de/by-2-0' })).toHaveAttribute('href', 'https://www.govdata.de/dl-de/by-2-0');
    expect(screen.getByRole('link', { name: 'Marktstammdatenregister' }).closest('li')).toHaveTextContent('Daten verändert');
    const charging = screen.getByRole('link', { name: 'Ladesäulenregister' }).closest('li');
    expect(charging).toHaveTextContent('Daten verändert');
    expect(charging?.querySelector('a[href="https://creativecommons.org/licenses/by/4.0/deed.de"]')).toHaveTextContent('CC BY 4.0');
  });
});
