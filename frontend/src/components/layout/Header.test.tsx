import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { Header } from './Header';

describe('Header', () => {
  it('links the main pages including the scenario and marks the current one', () => {
    render(<Header path="/szenario" />);

    const nav = screen.getByRole('navigation', { name: 'Hauptnavigation' });
    const links = within(nav).getAllByRole('link');
    expect(links.map((link) => link.getAttribute('href'))).toEqual(['/', '/ladesaeulen', '/szenario', '/rekorde', '/ueber']);
    expect(within(nav).getByRole('link', { name: 'Gedankenspiel' })).toHaveAttribute('aria-current', 'page');
    expect(within(nav).getByRole('link', { name: 'Dashboard' })).not.toHaveAttribute('aria-current');
  });

  it('opens and closes the mobile menu with the hamburger button', async () => {
    const user = userEvent.setup();
    render(<Header path="/" />);

    const button = screen.getByRole('button', { name: 'Menü öffnen' });
    expect(button).toHaveAttribute('aria-expanded', 'false');
    expect(screen.queryByRole('navigation', { name: 'Menü' })).not.toBeInTheDocument();

    await user.click(button);
    expect(button).toHaveAttribute('aria-expanded', 'true');
    expect(button).toHaveAccessibleName('Menü schließen');
    const menu = screen.getByRole('navigation', { name: 'Menü' });
    expect(button).toHaveAttribute('aria-controls', menu.id);
    expect(within(menu).getAllByRole('link').map((link) => link.textContent)).toEqual(['Dashboard', 'Ladesäulen', 'Gedankenspiel', 'Rekorde', 'Über', 'Leichte Sprache']);
    expect(within(menu).getByRole('link', { name: 'Dashboard' })).toHaveAttribute('aria-current', 'page');

    await user.click(button);
    expect(screen.queryByRole('navigation', { name: 'Menü' })).not.toBeInTheDocument();
  });

  it('closes the mobile menu with Escape and returns the focus to the button', async () => {
    const user = userEvent.setup();
    render(<Header path="/" />);

    await user.click(screen.getByRole('button', { name: 'Menü öffnen' }));
    await user.keyboard('{Escape}');

    expect(screen.queryByRole('navigation', { name: 'Menü' })).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Menü öffnen' })).toHaveFocus();
  });

  it('links the easy language page in the header and in the mobile menu', async () => {
    const user = userEvent.setup();
    render(<Header path="/" />);
    expect(screen.getByRole('link', { name: 'Leichte Sprache' })).toHaveAttribute('href', '/leichte-sprache');

    await user.click(screen.getByRole('button', { name: 'Menü öffnen' }));
    const menu = screen.getByRole('navigation', { name: 'Menü' });
    expect(within(menu).getByRole('link', { name: 'Leichte Sprache' })).toHaveAttribute('href', '/leichte-sprache');
  });

  it('switches to the pill navigation only from lg, where five items and the easy language link fit', () => {
    render(<Header path="/" />);
    expect(screen.getByRole('navigation', { name: 'Hauptnavigation' })).toHaveClass('hidden', 'lg:block');
    expect(screen.getByRole('button', { name: 'Menü öffnen' })).toHaveClass('lg:hidden');
    expect(screen.getByRole('link', { name: 'Leichte Sprache' })).toHaveClass('hidden', 'lg:inline-flex');
  });
});
