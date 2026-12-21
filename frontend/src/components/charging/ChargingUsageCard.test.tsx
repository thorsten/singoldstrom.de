import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { chargingUsage } from '../../test/fixtures';
import { ChargingUsageCard } from './ChargingUsageCard';

describe('ChargingUsageCard', () => {
  it('shows one sentence per group, the chart and its table', () => {
    render(<ChargingUsageCard usage={chargingUsage} />);

    expect(screen.getByRole('heading', { name: 'Auslastung' })).toBeInTheDocument();
    expect(screen.getByText('Schnelllader sind im Schnitt zu 18 % belegt und an 97 % der Zeit betriebsbereit.')).toBeInTheDocument();
    expect(screen.getByText('Normallader sind im Schnitt zu 9 % belegt und an 99 % der Zeit betriebsbereit.')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Auslastung nach Tageszeit, Schnell und Normal' })).toBeInTheDocument();
    const table = screen.getByRole('table', { name: 'Auslastung nach Tageszeit' });
    const rows = within(table).getAllByRole('row');
    expect(rows).toHaveLength(25);
    expect(rows[18]).toHaveTextContent('17 Uhr');
    expect(rows[18]).toHaveTextContent('41 %');
    // Stunde ohne Daten
    expect(rows[4]).toHaveTextContent('–');
    expect(screen.getByText(/Mittel aus 31 Tagen seit dem 21\.12\.2026, nur Ladepunkte mit Live-Status\. Quelle: MobiData BW\./)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Wie die Auslastung entsteht' })).toHaveAttribute('href', '/methodik#ladesaeulen');
  });

  it('names both series outside the colour', () => {
    render(<ChargingUsageCard usage={chargingUsage} />);
    const legend = screen.getByRole('list', { name: 'Legende' });
    expect(within(legend).getByText('Schnell')).toBeInTheDocument();
    expect(within(legend).getByText('Normal')).toBeInTheDocument();
  });

  it('shows only the groups that have data', () => {
    const { fast: _fast, ...groups } = chargingUsage.groups;
    render(<ChargingUsageCard usage={{ ...chargingUsage, groups }} />);

    expect(screen.queryByText(/Schnelllader/)).not.toBeInTheDocument();
    expect(within(screen.getByRole('list', { name: 'Legende' })).queryByText('Schnell')).not.toBeInTheDocument();
  });

  it('says from when the figures appear', () => {
    render(<ChargingUsageCard usage={{ ...chargingUsage, ready: false, readyFrom: '2027-01-04', from: null, to: null, days: 5, groups: {}, stations: {} }} />);

    expect(screen.getByText('Die Auswertung erscheint ab dem 04.01.2027, sobald 14 Tage Daten vorliegen.')).toBeInTheDocument();
    expect(screen.queryByRole('img')).not.toBeInTheDocument();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
  });

  it('gives no date before the first day of data', () => {
    render(<ChargingUsageCard usage={{ ...chargingUsage, ready: false, readyFrom: null, from: null, to: null, days: 0, groups: {}, stations: {} }} />);

    expect(screen.getByText('Die Auswertung erscheint, sobald 14 Tage Daten vorliegen.')).toBeInTheDocument();
  });
});
