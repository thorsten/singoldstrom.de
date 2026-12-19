import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { balcony } from '../../test/fixtures';
import { BalconyCard } from './BalconyCard';

describe('BalconyCard', () => {
  it('shows count, capacity, this year, a table per year and the sign-up link', () => {
    render(<BalconyCard data={balcony} />);

    expect(screen.getByRole('heading', { name: 'Balkonkraftwerke' })).toBeInTheDocument();
    expect(screen.getByText('412')).toBeInTheDocument();
    expect(screen.getByText(/318 kWp/)).toBeInTheDocument();
    expect(screen.getByText('+97 in diesem Jahr')).toBeInTheDocument();
    expect(screen.getByText(/20 % aller Solaranlagen/)).toBeInTheDocument();
    const table = screen.getByRole('table', { name: 'Neue Balkonkraftwerke je Jahr' });
    expect(table).toHaveTextContent('2024');
    expect(table).toHaveTextContent('180');
    expect(screen.getByText(/nur im Marktstammdatenregister gemeldete Geräte/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Balkonkraftwerk anmelden' })).toHaveAttribute('href', '/meine-anlage');
    expect(screen.getByRole('img', { name: 'Neue Balkonkraftwerke je Jahr seit 2023' })).toBeInTheDocument();
  });

  it('leaves out the total capacity when it is hidden', () => {
    render(<BalconyCard data={{ ...balcony, kwp: null }} />);
    expect(screen.getByText('+97 in diesem Jahr')).toBeInTheDocument();
    expect(screen.queryByText(/kWp ·/)).not.toBeInTheDocument();
  });

  it('renders nothing without balcony units', () => {
    const { container } = render(<BalconyCard data={{ ...balcony, units: 0, byYear: [] }} />);
    expect(container).toBeEmptyDOMElement();
  });
});
