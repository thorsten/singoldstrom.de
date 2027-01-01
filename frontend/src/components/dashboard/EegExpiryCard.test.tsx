import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { eegExpiry } from '../../test/fixtures';
import { EegExpiryCard } from './EegExpiryCard';

describe('EegExpiryCard', () => {
  it('shows the outlook, what already ended, the chart and a table per year', () => {
    render(<EegExpiryCard data={eegExpiry} />);

    expect(screen.getByRole('heading', { name: 'Ende der EEG-Förderung' })).toBeInTheDocument();
    expect(screen.getByText('5,3 MWp')).toBeInTheDocument();
    expect(screen.getByText('fallen bis Ende 2030 aus der Förderung: 321 Anlagen, 21 % der Leistung')).toBeInTheDocument();
    expect(screen.getByText('Schon ausgelaufen ist die Förderung für 686 kWp (45 Anlagen).')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: /Förderung endet, 2024 bis 2031/ })).toBeInTheDocument();
    expect(screen.getByText(/Ob eine Anlage tatsächlich\s+gefördert wird, wissen wir nicht/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'So rechnen wir' })).toHaveAttribute('href', '/methodik#eeg');
    expect(screen.getByText(/ohne Balkonkraftwerke/)).toBeInTheDocument();
    const table = screen.getByRole('table', { name: 'Solarleistung je Jahr, in dem die EEG-Förderung endet' });
    expect(table).toHaveTextContent('20271,0 MWp58');
    expect(table).toHaveTextContent('2024268 kWp14');
  });

  it('says so when no funding has ended yet, and counts a single unit', () => {
    render(
      <EegExpiryCard
        data={{ ...eegExpiry, totalKwp: 0, expired: { kwp: 0, units: 0 }, outlook: { untilYear: 2030, kwp: 9.9, units: 1 } }}
      />,
    );

    expect(screen.getByText('Bisher ist noch keine Förderung ausgelaufen.')).toBeInTheDocument();
    expect(screen.getByText('fallen bis Ende 2030 aus der Förderung: 1 Anlage, 0,0 % der Leistung')).toBeInTheDocument();
  });

  it('renders nothing without units', () => {
    const { container } = render(<EegExpiryCard data={{ ...eegExpiry, years: [] }} />);
    expect(container).toBeEmptyDOMElement();
  });
});
