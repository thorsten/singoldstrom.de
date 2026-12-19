import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { mockApi } from '../test/fixtures';

describe('StatusPage', () => {
  it('lists every source with a text level, not only a colour', async () => {
    mockApi();
    render(<App path="/status" />);
    expect(document.title).toBe('Status – Singoldstrom');
    const list = await screen.findByRole('list', { name: 'Datenquellen' });
    const items = within(list).getAllByRole('listitem');
    expect(items).toHaveLength(4);
    expect(within(items[0]!).getByText('Aktuell')).toBeInTheDocument();
    expect(within(items[1]!).getByText('Verzögert')).toBeInTheDocument();
    expect(within(items[1]!).getByText(/letzter Lauf fehlgeschlagen/)).toBeInTheDocument();
    expect(within(items[2]!).getByText('Gestört')).toBeInTheDocument();
    expect(within(items[3]!).getByText('Noch keine Daten')).toBeInTheDocument();
  });

  it('shows an error state', async () => {
    mockApi({}, ['/api/status']);
    render(<App path="/status" />);
    expect(await screen.findByText(/Status konnte nicht geladen werden/)).toBeInTheDocument();
  });
});
