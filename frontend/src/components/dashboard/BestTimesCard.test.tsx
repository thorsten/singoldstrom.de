import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { bestTimes } from '../../test/fixtures';
import { BestTimesCard, scoreLevel, windowLabel } from './BestTimesCard';

const NOW = new Date('2026-12-17T09:30:00+01:00');

describe('BestTimesCard', () => {
  it('shows the window as text and in the hour strip', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    expect(screen.getByRole('heading', { name: 'Beste Zeit für Strom' })).toBeInTheDocument();
    expect(screen.getByText('11–14 Uhr')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Beste Zeit heute 11 bis 14 Uhr' })).toBeInTheDocument();
    const strip = screen.getByRole('img', { name: 'Beste Zeit heute 11 bis 14 Uhr' });
    expect(strip.querySelectorAll('[data-window="true"]')).toHaveLength(3);
  });

  it('shows pending tomorrow', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    expect(screen.getByText('Empfehlung ab etwa 13 Uhr')).toBeInTheDocument();
  });

  it('says when today has no recommendation left', () => {
    const [today, tomorrow] = bestTimes.days;
    render(<BestTimesCard bestTimes={{ ...bestTimes, days: [{ ...today!, window: null }, tomorrow!] }} now={NOW} />);

    expect(screen.getByText('Für heute keine Empfehlung mehr')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Stundenwerte heute' })).toBeInTheDocument();
  });

  it('shows hatched cells without data and dims past hours', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    const cells = screen.getByRole('img', { name: 'Beste Zeit heute 11 bis 14 Uhr' }).children;
    expect(cells[2]).toHaveAttribute('data-level', '0');
    expect(cells[2]).toHaveClass('score-none');
    expect(cells[0]).toHaveClass('opacity-40');
    expect(cells[12]).not.toHaveClass('opacity-40');
  });

  it('shows the hourly values in a table on demand', async () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    await userEvent.click(screen.getByText('Stundenwerte anzeigen'));
    const table = screen.getByRole('table', { name: 'Stundenwerte heute' });
    const row = within(table).getByRole('row', { name: /11:00/ });
    expect(row).toHaveTextContent('80 %');
    expect(row).toHaveTextContent('6,0 ct/kWh');
  });

  it('maps scores to five levels', () => {
    expect(scoreLevel(null)).toBe(0);
    expect(scoreLevel(0)).toBe(1);
    expect(scoreLevel(0.39)).toBe(2);
    expect(scoreLevel(1)).toBe(5);
    expect(windowLabel({ from: '21:00', to: '24:00' })).toBe('21–24 Uhr');
    expect(windowLabel({ from: '09:00', to: '12:00' })).toBe('9–12 Uhr');
  });
});
