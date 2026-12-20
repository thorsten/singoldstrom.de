import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { StackedBar } from './StackedBar';

const segments = [
  { key: 'a', label: 'Sonne', value: 75, color: 'red' },
  { key: 'b', label: 'Wind', value: 25, color: 'blue' },
  { key: 'c', label: 'Kohle', value: 0, color: 'gray' },
];

describe('StackedBar', () => {
  it('names the shares for screen readers and in the legend', () => {
    render(<StackedBar label="Strommix" segments={segments} />);

    expect(screen.getByRole('img', { name: 'Strommix: Sonne 75 %, Wind 25 %, Kohle 0,0 %' })).toBeInTheDocument();
    const legend = screen.getByRole('list');
    expect(within(legend).getAllByRole('listitem').map((item) => item.textContent)).toEqual(['Sonne75 %', 'Wind25 %', 'Kohle0,0 %']);
  });

  it('draws no segment for a value of zero', () => {
    const { container } = render(<StackedBar label="Strommix" segments={segments} />);

    expect(container.querySelectorAll('[data-segment]')).toHaveLength(2);
  });

  it('draws nothing without any value', () => {
    const { container } = render(<StackedBar label="Strommix" segments={[{ key: 'a', label: 'Sonne', value: 0, color: 'red' }]} />);

    expect(container.querySelectorAll('[data-segment]')).toHaveLength(0);
  });

  it('shows an extra value per legend entry', () => {
    render(<StackedBar label="Strommix" segments={[{ key: 'a', label: 'Sonne', value: 10, color: 'red', detail: '25 MW' }]} />);

    expect(screen.getByText('25 MW')).toBeInTheDocument();
  });
});
