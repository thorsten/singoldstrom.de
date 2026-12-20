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
