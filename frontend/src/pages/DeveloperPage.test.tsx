import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { HOME_ASSISTANT_YAML } from '../lib/homeAssistant';
import { mockApi } from '../test/fixtures';

afterEach(() => {
  vi.unstubAllGlobals();
});

describe('DeveloperPage', () => {
  it('lists the endpoints of the OpenAPI document with purpose and link', async () => {
    mockApi();
    render(<App path="/entwickler" />);

    expect(document.title).toBe('API und Home Assistant – Singoldstrom');
    expect(screen.getByRole('heading', { level: 1, name: 'API und Home Assistant' })).toBeInTheDocument();
    const list = await screen.findByRole('list', { name: 'Endpunkte' });
    const items = within(list).getAllByRole('listitem');
    expect(items).toHaveLength(3);
    expect(items[0]).toHaveTextContent('/api/generation');
    expect(items[0]).toHaveTextContent('Geschätzte PV-Erzeugung eines Tages in Viertelstunden');
    expect(items[0]).toHaveTextContent('Parameter: date');
    expect(within(items[1] as HTMLElement).getByRole('link', { name: '/api/now' })).toHaveAttribute('href', '/api/now');
    // A path with a placeholder cannot be called as it is
    expect(items[2]).toHaveTextContent('/api/review/{year}');
    expect(within(items[2] as HTMLElement).queryByRole('link')).toBeNull();
    expect(screen.getByRole('link', { name: 'OpenAPI-Beschreibung (JSON)' })).toHaveAttribute('href', '/api/openapi.json');
  });

  it('states the rules of use and points to the licences', () => {
    mockApi();
    render(<App path="/entwickler" />);

    expect(screen.getByText(/Die Werte sind Schätzungen/)).toBeInTheDocument();
    expect(screen.getByText(/höchstens alle 5 Minuten/)).toBeInTheDocument();
    expect(screen.getByText(/wie im Feld/)).toHaveTextContent('attribution');
    expect(screen.getByText(/Felder können dazukommen/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Seite „Daten“' })).toHaveAttribute('href', '/daten');
  });

  it('shows the Home Assistant template and copies it', async () => {
    mockApi();
    const user = userEvent.setup();
    const writeText = vi.spyOn(navigator.clipboard, 'writeText').mockResolvedValue();
    render(<App path="/entwickler" />);

    const template = screen.getByTestId('home-assistant-yaml');
    expect(template.textContent).toBe(HOME_ASSISTANT_YAML);
    expect(template).toHaveTextContent('resource: https://singoldstrom.de/api/now');
    expect(template).toHaveTextContent('scan_interval: 900');
    expect(template).toHaveTextContent('device_class: power');
    expect(template).toHaveTextContent('device_class: energy');

    await user.click(screen.getByRole('button', { name: 'Kopieren' }));
    expect(writeText).toHaveBeenCalledWith(HOME_ASSISTANT_YAML);
    expect(await screen.findByRole('status')).toHaveTextContent('Kopiert.');
  });

  it('shows a hint when the document cannot be loaded', async () => {
    mockApi({}, ['/api/openapi.json']);
    render(<App path="/entwickler" />);

    expect(await screen.findByRole('alert')).toHaveTextContent('Die Liste der Endpunkte konnte nicht geladen werden.');
    expect(screen.getByTestId('home-assistant-yaml')).toBeInTheDocument();
  });
});
