import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { buildout } from '../../test/fixtures';
import { BuildoutChart } from './BuildoutChart';

describe('BuildoutChart', () => {
  it('shows yearly additions and switches to the total', async () => {
    render(<BuildoutChart years={buildout.years} currentYear={2026} />);

    expect(screen.getByRole('img', { name: /Stärkstes Jahr 2023 mit 3,6 MWp/ })).toBeInTheDocument();
    // 2004 is before the default start year
    expect(screen.queryByRole('cell', { name: '2004' })).not.toBeInTheDocument();
    expect(screen.getByRole('cell', { name: '2026' })).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Gesamt' }));
    expect(screen.getByRole('button', { name: 'Gesamt' })).toHaveAttribute('aria-pressed', 'true');
    expect(window.location.search).toBe('?ausbau=gesamt');
    expect(screen.getByRole('img', { name: /insgesamt, zuletzt 25,1 MWp/ })).toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'Ladeleistung' }));
    expect(screen.getByRole('img', { name: /zuletzt 666 kW an 8 Ladepunkten/ })).toBeInTheDocument();
    expect(screen.getByText(/laut Ladesäulenregister/)).toBeInTheDocument();
  });

  it('shows a dash where the storage capacity of a year is withheld', () => {
    const years = buildout.years.map((year) => ({ ...year, addedStorageKwh: null, cumulativeStorageKwh: null }));
    render(<BuildoutChart years={years} currentYear={2026} />);

    const table = screen.getByRole('table', { name: 'PV-Ausbau je Jahr' });
    expect(table).toHaveTextContent('–');
    expect(table).not.toHaveTextContent('1.210');
  });

  it('copes with withheld solar capacity: a dash in the table, the last known total in the description', async () => {
    const last = buildout.years.length - 1;
    const years = buildout.years.map((year, index) => (index === last ? { ...year, addedKwp: null, cumulativeKwp: null } : year));
    render(<BuildoutChart years={years} currentYear={2026} />);

    const rows = screen.getByRole('table', { name: 'PV-Ausbau je Jahr' }).querySelectorAll('tbody tr');
    expect(Array.from(rows).filter((row) => row.textContent.includes('––'))).toHaveLength(1);
    await userEvent.click(screen.getByRole('button', { name: 'Gesamt' }));
    const before = buildout.years[last - 1]?.cumulativeKwp ?? 0;
    expect(screen.getByRole('img', { name: new RegExp(`zuletzt ${(before / 1000).toFixed(1).replace('.', ',')} MWp`) })).toBeInTheDocument();
  });

  it('copes with no data', () => {
    render(<BuildoutChart years={[]} currentYear={2026} />);
    expect(screen.getByRole('img', { name: /Stärkstes Jahr –/ })).toBeInTheDocument();
  });
});
