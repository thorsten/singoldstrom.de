import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { mockApi, status } from '../test/fixtures';

describe('StatusPage', () => {
  it('lists every source with a text level, not only a colour', async () => {
    mockApi();
    render(<App path="/status" />);
    expect(document.title).toBe('Status – Singoldstrom');
    const list = await screen.findByRole('list', { name: 'Datenquellen' });
    const items = within(list).getAllByRole('listitem');
    expect(items).toHaveLength(5);
    expect(within(items[0]!).getByText('Aktuell')).toBeInTheDocument();
    expect(within(items[1]!).getByText('Verzögert')).toBeInTheDocument();
    expect(within(items[1]!).getByText(/letzter Lauf fehlgeschlagen/)).toBeInTheDocument();
    expect(within(items[2]!).getByText('Gestört')).toBeInTheDocument();
    expect(within(items[3]!).getByText('Noch keine Daten')).toBeInTheDocument();
    expect(within(items[4]!).getByText('1 Wasserkraftanlage ist keinem Pegel zugeordnet und zählt nicht mit.')).toBeInTheDocument();
    expect(within(items[0]!).queryByText(/Pegel zugeordnet/)).not.toBeInTheDocument();
  });

  it('names the data status instead of "never successful" when data exists without a run', async () => {
    mockApi({
      '/api/status': {
        ...status,
        sources: [
          {
            key: 'referenceYear',
            label: 'Referenzjahr für den Jahresrückblick (Open-Meteo-Archiv)',
            level: 'green',
            lastSuccessAt: null,
            lastRunAt: null,
            lastRunOk: null,
            dataUntil: '2025-12-31T23:59:59+01:00',
          },
        ],
      },
    });
    render(<App path="/status" />);
    const item = within(await screen.findByRole('list', { name: 'Datenquellen' })).getByRole('listitem');
    expect(item).toHaveTextContent('Daten bis 31.12.2025');
    expect(item).not.toHaveTextContent('Noch nie erfolgreich');
  });

  it('shows an error state', async () => {
    mockApi({}, ['/api/status']);
    render(<App path="/status" />);
    expect(await screen.findByText(/Status konnte nicht geladen werden/)).toBeInTheDocument();
  });
});
