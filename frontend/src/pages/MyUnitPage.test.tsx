import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { mockApi } from '../test/fixtures';

describe('MyUnitPage', () => {
  it('explains the registration and links to the MaStR', () => {
    mockApi();
    render(<App path="/meine-anlage" />);
    expect(screen.getByRole('heading', { level: 1, name: 'Meine Anlage fehlt?' })).toBeInTheDocument();
    expect(document.title).toBe('Meine Anlage fehlt? – Singoldstrom');
    expect(screen.getByRole('link', { name: /Marktstammdatenregister öffnen/ })).toHaveAttribute(
      'href',
      'https://www.marktstammdatenregister.de/MaStR',
    );
    expect(screen.getByText(/einmal pro Woche/)).toBeInTheDocument();
  });
});
