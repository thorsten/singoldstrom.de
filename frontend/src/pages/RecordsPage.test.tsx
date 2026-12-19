import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { mockApi, records } from '../test/fixtures';

describe('RecordsPage', () => {
  it('shows the main records, months, years and milestones', async () => {
    mockApi();
    render(<App path="/rekorde" />);
    expect(document.title).toBe('Rekorde – Singoldstrom');
    expect(screen.getByRole('heading', { level: 1, name: 'Rekorde' })).toBeInTheDocument();
    // Best day appears in the card and in the month table
    expect((await screen.findAllByText('148,2 MWh')).length).toBe(2);
    expect(screen.getByText('18,4 MW')).toBeInTheDocument();
    expect(screen.getByText('6 Stunden 15 Minuten')).toBeInTheDocument();
    expect(screen.getByText(/satellitenkorrigiert/)).toBeInTheDocument();
    const milestones = screen.getByRole('list', { name: 'Meilensteine' });
    expect(within(milestones).getByText(/noch nicht erreicht/)).toBeInTheDocument();
    expect(screen.getByRole('table', { name: 'Bester Tag je Monat' })).toBeInTheDocument();
    const years = screen.getByRole('table', { name: 'Jahre' });
    // Same column order as the month table: the right-aligned sum comes last, so it does not touch a left-aligned column
    expect(within(years).getAllByRole('columnheader').map((cell) => cell.textContent)).toEqual(['Jahr', 'Bester Tag', 'Summe']);
  });

  it('says so when there is no data yet', async () => {
    mockApi({ '/api/records': { ...records, bestDay: null, peak: null, longestGreen: null, months: [], years: [] } });
    render(<App path="/rekorde" />);
    expect(await screen.findByText(/Noch keine Daten/)).toBeInTheDocument();
  });

  it('shows an error state', async () => {
    mockApi({}, ['/api/records']);
    render(<App path="/rekorde" />);
    expect(await screen.findByText(/konnten nicht geladen werden/)).toBeInTheDocument();
  });
});
