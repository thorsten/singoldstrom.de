import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { bestTimes } from '../../test/fixtures';
import { BestTimesCard, currentLight, scoreLevel, windowLabel } from './BestTimesCard';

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

  it('places both days in the same three grid rows so the strips line up', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    const days = screen.getAllByTestId('best-times-day');
    expect(days).toHaveLength(2);
    for (const day of days) {
      expect(day).toHaveClass('grid-rows-subgrid', 'row-span-3');
      expect(day.children).toHaveLength(3);
    }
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

  it('marks the window by instant on the autumn change with two 02:00 hours', () => {
    const hour = (start: string) => ({ start, score: 0.5, renewableShare: 50, priceEurMwh: 80, pvKw: 0, trafficLight: null });
    const day = {
      date: '2026-10-25',
      pending: false,
      withoutGridForecast: false,
      // second 02:00 (CET) to 05:00
      window: { from: '02:00', to: '05:00', start: '2026-10-25T02:00:00+01:00', end: '2026-10-25T05:00:00+01:00' },
      trafficLight: [],
      hours: [
        hour('2026-10-25T00:00:00+02:00'),
        hour('2026-10-25T01:00:00+02:00'),
        hour('2026-10-25T02:00:00+02:00'),
        hour('2026-10-25T02:00:00+01:00'),
        hour('2026-10-25T03:00:00+01:00'),
        hour('2026-10-25T04:00:00+01:00'),
        hour('2026-10-25T05:00:00+01:00'),
      ],
    };
    render(<BestTimesCard bestTimes={{ ...bestTimes, days: [day] }} now={new Date('2026-10-24T12:00:00+02:00')} />);

    const cells = screen.getByRole('img', { name: 'Beste Zeit heute 2 bis 5 Uhr' }).children;
    expect(Array.from(cells).map((cell) => cell.getAttribute('data-window'))).toEqual([null, null, null, 'true', 'true', 'true', null]);
  });

  it('marks a recommendation without grid forecast', () => {
    const [today] = bestTimes.days;
    const tomorrow = { ...today!, date: '2026-12-18', withoutGridForecast: true };
    render(<BestTimesCard bestTimes={{ ...bestTimes, days: [today!, tomorrow] }} now={NOW} />);

    expect(screen.getAllByText('11–14 Uhr')).toHaveLength(2);
    expect(screen.getByText('Ohne Netzprognose: nur Börsenpreis und Solarprognose')).toBeInTheDocument();
  });

  it('maps scores to five levels', () => {
    expect(scoreLevel(null)).toBe(0);
    expect(scoreLevel(0)).toBe(1);
    expect(scoreLevel(0.39)).toBe(2);
    expect(scoreLevel(1)).toBe(5);
    expect(windowLabel({ from: '21:00', to: '24:00' })).toBe('21–24 Uhr');
    expect(windowLabel({ from: '09:00', to: '12:00' })).toBe('9–12 Uhr');
  });

  it('names the current traffic light', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    expect(screen.getByTestId('traffic-light-status')).toHaveTextContent('Stromampel jetzt: Gelb – durchschnittlich');
  });

  it.each([
    ['2026-12-17T11:10:00+01:00', 'Stromampel jetzt: Grün – viel Ökostrom im Netz'],
    ['2026-12-17T17:20:00+01:00', 'Stromampel jetzt: Rot – wenig Ökostrom, Verbrauch möglichst verschieben'],
    ['2026-12-17T18:05:00+01:00', 'Stromampel jetzt: Rot – Netzengpass in der Region'],
  ])('names the light at %s', (now, text) => {
    render(<BestTimesCard bestTimes={bestTimes} now={new Date(now)} />);

    expect(screen.getByTestId('traffic-light-status')).toHaveTextContent(text);
  });

  it('leaves out the status line when the current quarter has no value', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={new Date('2026-12-17T02:30:00+01:00')} />);

    expect(screen.queryByTestId('traffic-light-status')).not.toBeInTheDocument();
    expect(screen.getByTestId('traffic-light-strip')).toBeInTheDocument();
  });

  it('draws four quarters per hour with gaps and dims the past', () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    const cells = screen.getByTestId('traffic-light-strip').children;
    expect(cells).toHaveLength(96);
    expect(cells[8]).toHaveAttribute('data-light', 'none');
    expect(cells[8]).toHaveClass('score-none');
    expect(cells[44]).toHaveAttribute('data-light', 'green');
    expect(cells[44]).toHaveClass('bg-signal-green');
    expect(cells[72]).toHaveAttribute('data-light', 'congestion');
    expect(cells[72]).toHaveClass('bg-signal-red');
    expect(cells[0]).toHaveClass('opacity-40');
    expect(cells[38]).not.toHaveClass('opacity-40');
  });

  it('names the traffic light per hour in the table', async () => {
    render(<BestTimesCard bestTimes={bestTimes} now={NOW} />);

    await userEvent.click(screen.getByText('Stundenwerte anzeigen'));
    const table = screen.getByRole('table', { name: 'Stundenwerte heute' });
    expect(within(table).getByRole('columnheader', { name: 'Ampel' })).toBeInTheDocument();
    expect(within(table).getByRole('row', { name: /11:00/ })).toHaveTextContent('grün');
    expect(within(table).getByRole('row', { name: /18:00/ })).toHaveTextContent('Netzengpass');
    expect(within(table).getByRole('row', { name: /00:00/ })).toHaveTextContent('gelb');
  });

  it('shows no traffic light without data', async () => {
    const [today, tomorrow] = bestTimes.days;
    render(<BestTimesCard bestTimes={{ ...bestTimes, days: [{ ...today!, trafficLight: [] }, tomorrow!] }} now={NOW} />);

    expect(screen.queryByTestId('traffic-light-status')).not.toBeInTheDocument();
    expect(screen.queryByTestId('traffic-light-strip')).not.toBeInTheDocument();
    await userEvent.click(screen.getByText('Stundenwerte anzeigen'));
    expect(screen.queryByRole('columnheader', { name: 'Ampel' })).not.toBeInTheDocument();
  });

  it('finds the quarter that contains now', () => {
    const quarters = [{ start: '2026-12-17T10:00:00+01:00', light: 'red' as const }];
    expect(currentLight(quarters, new Date('2026-12-17T10:14:59+01:00'))).toBe('red');
    expect(currentLight(quarters, new Date('2026-12-17T10:15:00+01:00'))).toBeNull();
    expect(currentLight(quarters, new Date('2026-12-17T09:59:59+01:00'))).toBeNull();
  });

  it('offers the calendar subscription', () => {
    render(<BestTimesCard bestTimes={bestTimes} />);
    expect(screen.getByText('Im Kalender abonnieren')).toBeInTheDocument();
  });
});
