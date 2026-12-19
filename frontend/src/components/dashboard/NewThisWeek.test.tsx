import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { latestChanges } from '../../test/fixtures';
import { NewThisWeek } from './NewThisWeek';

describe('NewThisWeek', () => {
  it('renders the sentence', () => {
    render(<NewThisWeek changes={latestChanges} />);
    expect(screen.getByTestId('new-this-week')).toHaveTextContent('Seit dem 10.12.2026: 12 neue Anlagen');
  });

  it('renders nothing without changes', () => {
    const { container } = render(<NewThisWeek changes={null} />);
    expect(container).toBeEmptyDOMElement();
  });
});
