import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { Accuracy } from '../../api/types';
import { mockApi } from '../../test/fixtures';
import { AccuracySection, formatDeviation } from './AccuracySection';

describe('formatDeviation', () => {
  it('signs the rounded percent value', () => {
    expect(formatDeviation(1)).toBe('+100 %');
    expect(formatDeviation(-0.1)).toBe('−10 %');
    expect(formatDeviation(0.004)).toBe('±0 %');
    expect(formatDeviation(null)).toBe('–');
  });
});

describe('AccuracySection', () => {
  it('sums up the window and lists the days, newest first', async () => {
    mockApi();
    render(<AccuracySection />);

    expect(screen.getByRole('heading', { name: 'Wie gut trifft das Wettermodell?' })).toBeInTheDocument();
    expect(screen.getByText(/Maßstab ist der Satellit, keine Messung an den Anlagen/)).toBeInTheDocument();
    const summary = await screen.findByTestId('accuracy-summary');
    expect(summary).toHaveTextContent('Vom 13.12.2026 bis 15.12.2026 (3 Tage) lag das Wettermodell in der Summe 18 % über dem Satellitenwert');
    expect(summary).toHaveTextContent('(4,7 MWh gegen 4,0 MWh)');
    expect(summary).toHaveTextContent('gewichtet nach Ertrag, beträgt 33 %');
    expect(summary).toHaveTextContent('An 1 von 3 Tagen lag das Modell zu hoch');

    const rows = within(screen.getByRole('table')).getAllByRole('row');
    expect(rows).toHaveLength(4);
    expect(rows[1]).toHaveTextContent('15.12.2026');
    expect(rows[1]).toHaveTextContent('–');
    expect(rows[1]?.querySelector('[data-direction]')).toBeNull();
    expect(rows[2]).toHaveTextContent('14.12.20262,7 MWh3,0 MWh−10 %');
    expect(rows[2]?.querySelector('[data-direction="under"]')).toHaveStyle({ width: '5%' });
    expect(rows[3]).toHaveTextContent('+100 %');
    expect(rows[3]?.querySelector('[data-direction="over"]')).toHaveStyle({ width: '50%' });
    expect(screen.queryByTestId('accuracy-empty')).not.toBeInTheDocument();
  });

  it('says so while no day is comparable yet', async () => {
    mockApi({ '/api/accuracy': { windowDays: 30, days: [], summary: null } satisfies Accuracy });
    render(<AccuracySection />);

    expect(await screen.findByTestId('accuracy-empty')).toHaveTextContent('höchstens 30 Tage zurück');
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
    expect(screen.queryByTestId('accuracy-summary')).not.toBeInTheDocument();
  });

  it('words a single day and a model below the satellite', async () => {
    const single: Accuracy = {
      windowDays: 30,
      days: [{ date: '2026-12-14', modelKwh: 2700, satelliteKwh: 3000, deviation: -0.1 }],
      summary: { from: '2026-12-14', to: '2026-12-14', days: 1, modelKwh: 2700, satelliteKwh: 3000, bias: -0.1, meanAbsoluteDeviation: 0.1, overestimatedDays: 0 },
    };
    mockApi({ '/api/accuracy': single });
    render(<AccuracySection />);

    const summary = await screen.findByTestId('accuracy-summary');
    expect(summary).toHaveTextContent('Am 14.12.2026 lag das Wettermodell in der Summe 10 % unter dem Satellitenwert');
    expect(summary).toHaveTextContent('An 0 von 1 Tag lag das Modell zu hoch');
  });

  it('words a model level with the satellite', async () => {
    const level: Accuracy = {
      windowDays: 30,
      days: [{ date: '2026-12-14', modelKwh: 3000, satelliteKwh: 3000, deviation: 0 }],
      summary: { from: '2026-12-13', to: '2026-12-14', days: 2, modelKwh: 6000, satelliteKwh: 6000, bias: 0.001, meanAbsoluteDeviation: 0.02, overestimatedDays: 1 },
    };
    mockApi({ '/api/accuracy': level });
    render(<AccuracySection />);

    expect(await screen.findByTestId('accuracy-summary')).toHaveTextContent('in der Summe gleichauf mit dem Satellitenwert');
  });

  it('reports a failed request', async () => {
    mockApi({}, ['/api/accuracy']);
    render(<AccuracySection />);

    expect(await screen.findByText('Die Prognosegüte konnte nicht geladen werden.')).toBeInTheDocument();
  });
});
