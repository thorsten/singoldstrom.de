import { act, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { EquivalentLine } from './EquivalentLine';

function mockReducedMotion(reduce: boolean) {
  vi.spyOn(window, 'matchMedia').mockImplementation(
    (query: string) => ({ matches: reduce && query.includes('reduce'), media: query, addEventListener: vi.fn(), removeEventListener: vi.fn() }) as unknown as MediaQueryList,
  );
}

describe('EquivalentLine', () => {
  afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
  });

  it('rotates the sentences', () => {
    vi.useFakeTimers();
    mockReducedMotion(false);
    render(<EquivalentLine sentences={['A', 'B']} intervalMs={1000} />);
    expect(screen.getByTestId('equivalent')).toHaveTextContent('A');
    act(() => void vi.advanceTimersByTime(1000));
    expect(screen.getByTestId('equivalent')).toHaveTextContent('B');
    act(() => void vi.advanceTimersByTime(1000));
    expect(screen.getByTestId('equivalent')).toHaveTextContent('A');
  });

  it('stays on the first sentence with reduced motion', () => {
    vi.useFakeTimers();
    mockReducedMotion(true);
    render(<EquivalentLine sentences={['A', 'B']} intervalMs={1000} />);
    act(() => void vi.advanceTimersByTime(5000));
    expect(screen.getByTestId('equivalent')).toHaveTextContent('A');
  });

  it('renders nothing without sentences', () => {
    const { container } = render(<EquivalentLine sentences={[]} />);
    expect(container).toBeEmptyDOMElement();
  });
});
