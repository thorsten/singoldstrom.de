import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { AboutPage } from './AboutPage';

describe('AboutPage', () => {
  it('introduces the project and its author', () => {
    render(<AboutPage />);

    expect(screen.getByRole('heading', { level: 1, name: 'Über das Projekt' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Über mich' })).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Thorsten Rinne' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'E-Mail' })).toHaveAttribute('href', 'mailto:thorsten@singoldstrom.de');
  });

  it('explains that the energy carrier decides what counts as renewable', () => {
    render(<AboutPage />);

    expect(screen.getByRole('heading', { name: 'Was als erneuerbar zählt' })).toBeInTheDocument();
    expect(screen.getByText(/Entscheidend ist der Energieträger aus dem Marktstammdatenregister, nicht der Anlagentyp/)).toBeInTheDocument();
    expect(screen.getByText(/Blockheizkraftwerke mit Erdgas\s+\(Kraft-Wärme-Kopplung\) erscheinen deshalb nur im Strommix/)).toBeInTheDocument();
    expect(screen.getByText(/Energienutzungsplan zählen nur regenerative Erzeugung/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Was zählt als erneuerbar?' })).toHaveAttribute('href', '/methodik#erneuerbar');
  });

  it('names the source of the discharge values', () => {
    render(<AboutPage />);

    expect(screen.getByText(/Gewässerkundlichen Dienst Bayern\s+\(Datenquelle: Bayerisches Landesamt für Umwelt,/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'www.lfu.bayern.de' })).toHaveAttribute('href', 'https://www.lfu.bayern.de');
  });

  it('links the methodology, the source code and the data', () => {
    render(<AboutPage />);

    expect(screen.getByRole('link', { name: 'Methodik' })).toHaveAttribute('href', '/methodik');
    expect(screen.getByRole('heading', { name: 'Quellcode' })).toBeInTheDocument();
    expect(screen.getByText(/mit Claude Code gebaut/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'github.com/thorsten/singoldstrom.de' })).toHaveAttribute(
      'href',
      'https://github.com/thorsten/singoldstrom.de',
    );
    expect(screen.getByRole('link', { name: 'Daten' })).toHaveAttribute('href', '/daten');
    expect(screen.getByRole('link', { name: 'Status' })).toHaveAttribute('href', '/status');
  });
});
