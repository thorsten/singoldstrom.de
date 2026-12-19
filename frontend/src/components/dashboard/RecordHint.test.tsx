import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { records } from '../../test/fixtures';
import { RecordHint } from './RecordHint';

describe('RecordHint', () => {
  it('renders nothing without a record today', () => {
    const { container } = render(<RecordHint records={records} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('names the records that fall today and links to the page', () => {
    render(<RecordHint records={{ ...records, today: { ...records.today, records: ['peak', 'bestDay'] } }} />);
    expect(screen.getByText(/höchste Leistung/)).toBeInTheDocument();
    expect(screen.getByText(/ertragsreichster Tag/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /Alle Rekorde/ })).toHaveAttribute('href', '/rekorde');
  });
});
