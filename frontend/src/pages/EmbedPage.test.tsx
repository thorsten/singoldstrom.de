import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { mockApi } from '../test/fixtures';

const code = (): string => screen.getByTestId('embed-code').textContent ?? '';

describe('EmbedPage', () => {
  it('shows a preview and the code with the defaults', () => {
    mockApi();
    render(<App path="/einbetten" />);

    expect(document.title).toBe('Einbetten und Kiosk – Singoldstrom');
    expect(screen.getByRole('heading', { level: 1, name: 'Einbetten und Kiosk' })).toBeInTheDocument();
    const preview = screen.getByTitle('Sonnenstrom in Schwabmünchen');
    expect(preview.tagName).toBe('IFRAME');
    expect(preview).toHaveAttribute('src', '/widget');
    expect(preview).toHaveAttribute('width', '320');
    expect(preview).toHaveAttribute('height', '200');
    expect(code()).toBe(
      '<iframe src="https://singoldstrom.de/widget" title="Sonnenstrom in Schwabmünchen" width="320" height="200" loading="lazy" style="border:0"></iframe>',
    );
    expect(screen.getByRole('radio', { name: 'Automatisch' })).toBeChecked();
  });

  it('builds the embed code from the chosen options', async () => {
    mockApi();
    const user = userEvent.setup();
    const writeText = vi.spyOn(navigator.clipboard, 'writeText').mockResolvedValue();
    render(<App path="/einbetten" />);

    await user.click(screen.getByRole('radio', { name: 'Dunkel' }));
    await user.selectOptions(screen.getByRole('combobox', { name: 'Größe' }), '400 × 240');

    expect(code()).toContain('src="https://singoldstrom.de/widget?theme=dunkel"');
    expect(code()).toContain('width="400" height="240"');
    const preview = screen.getByTitle('Sonnenstrom in Schwabmünchen');
    expect(preview).toHaveAttribute('src', '/widget?theme=dunkel');
    expect(preview).toHaveAttribute('width', '400');

    await user.click(screen.getByRole('button', { name: 'Kopieren' }));
    expect(writeText).toHaveBeenCalledWith(code());
  });

  it('offers the full width and the light scheme', async () => {
    mockApi();
    const user = userEvent.setup();
    render(<App path="/einbetten" />);

    await user.click(screen.getByRole('radio', { name: 'Hell' }));
    await user.selectOptions(screen.getByRole('combobox', { name: 'Größe' }), 'volle Breite × 220');

    expect(code()).toContain('theme=hell');
    expect(code()).toContain('width="100%" height="220"');
  });

  it('tells site owners what happens to their visitors', () => {
    mockApi();
    render(<App path="/einbetten" />);

    expect(
      screen.getByText(/Beim Laden des Widgets fragt der Browser Ihrer Besucher singoldstrom\.de an\. Dabei fällt die IP-Adresse im Server-Log an, sonst nichts; es gibt keine Cookies\./),
    ).toBeInTheDocument();
  });

  it('explains the kiosk mode with its parameters', () => {
    mockApi();
    render(<App path="/einbetten" />);

    expect(screen.getByRole('heading', { name: 'Kiosk-Modus' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Kiosk-Modus öffnen' })).toHaveAttribute('href', '/kiosk');
    const table = screen.getByRole('table', { name: 'Parameter des Kiosk-Modus' });
    for (const parameter of ['sekunden', 'ansichten', 'theme']) {
      expect(within(table).getByRole('rowheader', { name: parameter })).toBeInTheDocument();
    }
    expect(within(table).getByText(/jetzt, kurve, ausbau, mix, zeit, netz/)).toBeInTheDocument();
    expect(within(table).getByText(/von 10 bis 120\. Standard: 20\./)).toBeInTheDocument();
  });
});

describe('privacy and footer', () => {
  it('names the widget and the grid page in the privacy policy', () => {
    mockApi();
    render(<App path="/datenschutz" />);

    expect(screen.getByRole('heading', { name: 'Eingebettetes Widget' })).toBeInTheDocument();
    expect(screen.getByText(/Dabei fällt die IP-Adresse im Server-Log an, sonst nichts; es gibt keine Cookies\./)).toBeInTheDocument();
    expect(screen.getByText(/ruft unser Server bei Energy-Charts ab/)).toBeInTheDocument();
  });

  it('links the embed page in the footer', () => {
    mockApi();
    render(<App path="/ueber" />);

    expect(screen.getByRole('link', { name: 'Einbetten und Kiosk' })).toHaveAttribute('href', '/einbetten');
  });
});
