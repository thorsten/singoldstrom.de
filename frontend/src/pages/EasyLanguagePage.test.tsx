import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { App } from '../App';
import { mockApi } from '../test/fixtures';

const SECTIONS = [
  'Was ist Singoldstrom?',
  'Strom von der Sonne',
  'Was zeigt die große Zahl?',
  'Woher kommen die Zahlen?',
  'Das ist eine Schätzung',
  'Wann ist eine gute Zeit für Strom?',
];

describe('EasyLanguagePage', () => {
  it('explains the dashboard in short sections', () => {
    mockApi();
    render(<App path="/leichte-sprache" />);
    expect(document.title).toBe('Leichte Sprache – Singoldstrom');
    expect(screen.getByRole('heading', { level: 1, name: 'Leichte Sprache' })).toBeInTheDocument();
    for (const section of SECTIONS) {
      expect(screen.getByRole('heading', { level: 2, name: section })).toBeInTheDocument();
    }
  });
});
