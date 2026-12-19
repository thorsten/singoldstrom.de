import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { mockApi } from '../../test/fixtures';
import { ReviewTeaser } from './ReviewTeaser';

describe('ReviewTeaser', () => {
  it('links last year in January', async () => {
    mockApi({ '/api/review': { years: [2026, 2025] } });
    render(<ReviewTeaser now={new Date('2027-01-08T10:00:00Z')} />);
    expect(await screen.findByRole('link', { name: /Rückblick 2026/ })).toHaveAttribute('href', '/rueckblick/2026');
  });

  it('stays hidden outside January or without last year', async () => {
    const fetchMock = mockApi({ '/api/review': { years: [2025] } });
    const { container, rerender } = render(<ReviewTeaser now={new Date('2027-01-08T10:00:00Z')} />);
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(fetchMock).toHaveBeenCalled();
    expect(container).toBeEmptyDOMElement();
    rerender(<ReviewTeaser now={new Date('2026-12-08T10:00:00Z')} />);
    expect(container).toBeEmptyDOMElement();
  });
});
