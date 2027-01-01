import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { CalendarSubscribe } from './CalendarSubscribe';

describe('CalendarSubscribe', () => {
  it('offers a webcal link and the address', async () => {
    render(<CalendarSubscribe origin="https://singoldstrom.de" />);
    await userEvent.click(screen.getByText('Im Kalender abonnieren'));
    expect(screen.getByRole('link', { name: /Kalender abonnieren/ })).toHaveAttribute('href', 'webcal://singoldstrom.de/api/best-times.ics');
    expect(screen.getByDisplayValue('https://singoldstrom.de/api/best-times.ics')).toBeInTheDocument();
    expect(screen.getByLabelText('Adresse für Google Kalender und Outlook')).toHaveValue('https://singoldstrom.de/api/best-times.ics');
  });
});
