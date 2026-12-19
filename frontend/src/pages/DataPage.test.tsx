import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { mockApi } from '../test/fixtures';

describe('DataPage', () => {
  it('lists every file with download link, sources and licence', () => {
    mockApi();
    render(<App path="/daten" />);
    expect(document.title).toBe('Daten – Singoldstrom');
    for (const name of ['tagesertraege', 'zubau', 'nutzungsbereiche', 'e-auto-anteil']) {
      expect(screen.getByRole('link', { name: new RegExp(`${name}\\.csv`) })).toHaveAttribute('href', `/api/data/${name}.csv`);
    }
    expect(screen.getAllByText(/CC BY 4\.0/).length).toBeGreaterThan(0);
    expect(screen.getAllByText(/dl-de\/by-2-0/).length).toBeGreaterThan(0);
    expect(screen.getByText(/keine einzelnen Anlagen/i)).toBeInTheDocument();
  });
});
