import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App, normalizePath } from './App';

describe('App', () => {
  it('normalizes trailing slashes', () => {
    expect(normalizePath('/')).toBe('/');
    expect(normalizePath('/impressum/')).toBe('/impressum');
    expect(normalizePath('')).toBe('/');
  });

  it.each([
    ['/ueber', 'Über das Projekt'],
    ['/methodik', 'Methodik'],
    ['/ladesaeulen', 'Ladesäulen in Schwabmünchen'],
    ['/impressum', 'Impressum'],
    ['/datenschutz', 'Datenschutz'],
    ['/gibtsnicht', 'Seite nicht gefunden'],
  ])('renders %s', (path, heading) => {
    render(<App path={path} />);
    expect(screen.getByRole('heading', { level: 1, name: heading })).toBeInTheDocument();
  });

  it('renders header, footer and the private-project notice', () => {
    render(<App path="/impressum" />);
    expect(screen.getByRole('navigation', { name: 'Hauptnavigation' })).toBeInTheDocument();
    expect(screen.getByText(/Ein privates Projekt aus Schwabmünchen – kein offizielles/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Marktstammdatenregister' })).toBeInTheDocument();
    expect(document.title).toBe('Impressum – Singoldstrom');
    expect(screen.getByRole('link', { name: 'thorsten@singoldstrom.de' })).toHaveAttribute('href', 'mailto:thorsten@singoldstrom.de');
  });

  it('marks the current navigation item', () => {
    render(<App path="/" />);
    expect(screen.getByRole('link', { name: 'Dashboard' })).toHaveAttribute('aria-current', 'page');
  });

  it('links the charging page from the navigation', () => {
    render(<App path="/ladesaeulen" />);
    expect(screen.getByRole('link', { name: 'Ladesäulen' })).toHaveAttribute('href', '/ladesaeulen');
    expect(screen.getByRole('link', { name: 'Ladesäulen' })).toHaveAttribute('aria-current', 'page');
    expect(document.title).toBe('Ladesäulen – Singoldstrom');
  });
});
