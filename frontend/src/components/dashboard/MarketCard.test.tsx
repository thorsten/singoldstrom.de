import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { market } from '../../test/fixtures';
import { MarketCard } from './MarketCard';

describe('MarketCard', () => {
  it('shows the value so far and the negative prices of today', () => {
    render(<MarketCard market={market} />);

    expect(screen.getByRole('heading', { name: 'Sonnenstrom am Strommarkt' })).toBeInTheDocument();
    expect(screen.getByTestId('market-value')).toHaveTextContent('≈ 452 €');
    expect(screen.getByText('bei 10,0 MWh geschätzter Erzeugung')).toBeInTheDocument();
    expect(screen.getByTestId('market-negative')).toHaveTextContent('4 Stunden');
    expect(screen.getByText('dabei 6,2 MWh erzeugt')).toBeInTheDocument();
    expect(screen.getByText(/Nicht die tatsächliche Vergütung/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Stromnetz/ })).toHaveAttribute('href', '/netz');
  });

  it('says so when today has no negative prices', () => {
    render(<MarketCard market={{ ...market, today: { ...market.today!, negativeHours: 0, negativeEnergyKwh: 0 } }} />);

    expect(screen.getByText('Heute keine negativen Preise')).toBeInTheDocument();
  });

  it('labels the daily bars and marks today as running', () => {
    render(<MarketCard market={market} />);

    expect(screen.getByRole('img', { name: /Marktwert pro Tag im Dezember 2026/ })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: '17.12. (läuft noch)' })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: '16.12. (unvollständig)' })).toBeInTheDocument();
  });

  it('hides the year toggle with only one month', () => {
    render(<MarketCard market={market} />);

    expect(screen.queryByRole('button', { name: 'Jahr' })).not.toBeInTheDocument();
  });

  it('switches to months when there are at least two', async () => {
    const months = [{ ...market.months[0]!, month: '2026-11', valueEur: 5000 }, market.months[0]!];
    render(<MarketCard market={{ ...market, months }} />);

    await userEvent.click(screen.getByRole('button', { name: 'Jahr' }));
    expect(screen.getByRole('button', { name: 'Jahr' })).toHaveAttribute('aria-pressed', 'true');
    expect(window.location.search).toBe('?markt=jahr');
    expect(screen.getByRole('img', { name: /Marktwert pro Monat/ })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: 'November 2026' })).toBeInTheDocument();
  });

  it('claims nothing about today without data for today', () => {
    render(<MarketCard market={{ ...market, today: null }} />);

    expect(screen.getByTestId('market-value')).toHaveTextContent('–');
    expect(screen.getByTestId('market-negative')).toHaveTextContent('–');
    expect(screen.queryByText('Heute keine negativen Preise')).not.toBeInTheDocument();
    // The last stored day is not today: it must not be marked as running
    expect(screen.queryByText(/läuft noch\)/)).not.toBeInTheDocument();
    expect(screen.getByRole('img', { name: /Marktwert pro Tag im Dezember 2026/ })).toBeInTheDocument();
  });

  it('shows a placeholder until the first day is computed', () => {
    render(<MarketCard market={{ ...market, today: null, days: [], months: [] }} />);

    expect(screen.getByRole('heading', { name: 'Sonnenstrom am Strommarkt' })).toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent('Noch keine Marktdaten');
    expect(screen.queryByRole('img')).not.toBeInTheDocument();
  });

  it('explains negative prices on request', async () => {
    render(<MarketCard market={market} />);

    await userEvent.click(screen.getByText('Was bedeuten negative Strompreise?'));
    expect(screen.getByText(/Mittag/)).toBeVisible();
  });
});
