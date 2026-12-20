import { render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { gridPricesWithTomorrow, mockApi } from '../../test/fixtures';
import { PriceHeatmap } from './PriceHeatmap';

/** Donnerstag, 17.12.2026, 13:20 Uhr in Berlin; nur Date wird ersetzt, damit fetch und findBy* normal laufen */
function at(time = '2026-12-17T12:20:00Z'): void {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(new Date(time));
}

async function renderHeatmap(overrides: Parameters<typeof mockApi>[0] = {}): Promise<HTMLElement> {
  mockApi(overrides);
  render(<PriceHeatmap />);
  await screen.findByRole('img', { name: /Börsenstrompreise je Viertelstunde/ });

  return screen.getByRole('region', { name: 'Börsenstrompreise der letzten 30 Tage' });
}

const rows = (card: HTMLElement): HTMLElement[] => Array.from(card.querySelectorAll<HTMLElement>('.price-row'));

describe('PriceHeatmap orientation', () => {
  it('marks today and the running quarter hour', async () => {
    at();
    const card = await renderHeatmap();

    const today = rows(card)[0]!;
    expect(today).toHaveAttribute('data-kind', 'today');
    expect(within(today).getByText('Heute')).toBeInTheDocument();
    expect(within(today).getByText('jetzt')).toBeInTheDocument();
    expect(card.querySelectorAll('.price-cells .price-now')).toHaveLength(1);
    expect(card.querySelector('[data-day="0"][data-slot="53"]')).toHaveClass('price-now');
    expect(rows(card).map((row) => row.querySelector('.price-label')?.textContent)).toEqual(['Heute', 'Mi 16.12.', 'Di 15.12.']);
  });

  it('shows no marker when the answer is from yesterday', async () => {
    at('2026-12-17T23:10:00Z');
    const card = await renderHeatmap();

    expect(card.querySelectorAll('.price-cells .price-now')).toHaveLength(0);
    expect(card.querySelector('.price-now-label')).toBeNull();
  });

  it('puts tomorrow on top once it has prices', async () => {
    at();
    const card = await renderHeatmap({ '/api/grid/prices': gridPricesWithTomorrow });

    const [tomorrow, today] = rows(card);
    expect(tomorrow).toHaveAttribute('data-kind', 'tomorrow');
    expect(within(tomorrow!).getByText('Morgen')).toBeInTheDocument();
    expect(today).toHaveAttribute('data-kind', 'today');
    expect(within(tomorrow!).queryByText('jetzt')).toBeNull();
    expect(screen.getByRole('img', { name: /vom 12\.12\. bis 18\.12\./ })).toBeInTheDocument();
  });

  it('sets the weekend apart and leaves a gap between the weeks', async () => {
    at();
    const card = await renderHeatmap({ '/api/grid/prices': gridPricesWithTomorrow });

    const weekend = Array.from(card.querySelectorAll('.price-label[data-weekend]')).map((label) => label.textContent);
    expect(weekend).toEqual(['So 13.12.', 'Sa 12.12.']);
    const gaps = rows(card).filter((row) => row.hasAttribute('data-week-gap'));
    expect(gaps.map((row) => row.querySelector('.price-label')?.textContent)).toEqual(['So 13.12.']);
  });

  it('draws guides at 6, 12 and 18 o\'clock across the grid', async () => {
    at();
    const card = await renderHeatmap();

    const guides = Array.from(card.querySelectorAll<HTMLElement>('.price-guides > span')).map((guide) => guide.style.left);
    expect(guides).toEqual(['25%', '50%', '75%']);
    expect(Array.from(card.querySelectorAll('.price-axis > span')).map((label) => label.textContent)).toEqual(['0 Uhr', '6 Uhr', '12 Uhr', '18 Uhr', '24 Uhr']);
  });
});
