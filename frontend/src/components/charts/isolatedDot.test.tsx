import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { isolatedDot } from './isolatedDot';

interface Row {
  value: number | null;
}

const value = (row: Row): number | null => row.value;

function dots(rows: Row[], connectNulls = false): number {
  const Dot = isolatedDot(rows, value, '#000', connectNulls);
  render(<svg>{rows.map((_row, index) => Dot({ cx: index * 10, cy: 5, index }))}</svg>);
  return screen.queryAllByTestId('isolated-dot').length;
}

describe('isolatedDot', () => {
  it('marks a value without neighbours', () => {
    expect(dots([{ value: 1 }, { value: null }, { value: 2 }, { value: 3 }])).toBe(1);
  });

  it('draws nothing inside a line', () => {
    expect(dots([{ value: 1 }, { value: 2 }, { value: 3 }])).toBe(0);
  });

  it('marks only a lone value when gaps are connected', () => {
    expect(dots([{ value: 1 }, { value: null }, { value: 2 }], true)).toBe(0);
  });

  it('marks the single value of a connected series', () => {
    expect(dots([{ value: null }, { value: 2 }, { value: null }], true)).toBe(1);
  });

  it('draws nothing without a position', () => {
    const Dot = isolatedDot([{ value: 1 }], value, '#000');
    render(<svg>{Dot({ cx: null, cy: 5, index: 0 })}{Dot({ cx: 1, cy: 5 })}</svg>);
    expect(screen.queryAllByTestId('isolated-dot')).toHaveLength(0);
  });
});
