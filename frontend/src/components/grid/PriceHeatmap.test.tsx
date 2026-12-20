import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { gridPrices, gridPricesWithTomorrow, mockApi } from '../../test/fixtures';
import { PriceHeatmap } from './PriceHeatmap';
import { TypicalDayTooltip } from './TypicalDayChart';

/** Donnerstag, 17.12.2026, 13:20 Uhr in Berlin; nur Date wird ersetzt, damit fetch und findBy* normal laufen */
function at(time = '2026-12-17T12:20:00Z'): void {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(new Date(time));
}

async function renderHeatmap(overrides: Parameters<typeof mockApi>[0] = {}): Promise<HTMLElement> {
  mockApi(overrides);
  render(<PriceHeatmap />);
  await screen.findByRole('img', { name: /Börsenstrompreise je/ });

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

describe('PriceHeatmap summaries', () => {
  it('shows the four figures above the heatmap', async () => {
    at();
    const card = await renderHeatmap();

    const figures = Array.from(card.querySelectorAll('dl > div')).map((figure) => figure.textContent);
    expect(figures).toEqual([
      'Ø Preis der 3 Tage11,3 ct/kWh',
      'Günstigste Stunde6,5 ct/kWhDo., 17.12., 13–14 Uhr',
      'Teuerste Stunde15,3 ct/kWhDo., 17.12., 18–19 Uhr',
      'Stunden mit negativem Preis0,25 Std.in 3 Tagen',
    ]);
  });

  it('shows dashes while there is no summary', async () => {
    at();
    const card = await renderHeatmap({
      '/api/grid/prices': { ...gridPrices, summary: { average: null, cheapestHour: null, dearestHour: null, negativeHours: 0 } },
    });

    expect(Array.from(card.querySelectorAll('dl dd > span:first-child')).map((value) => value.textContent)).toEqual(['–', '–', '–', '0 Std.']);
  });

  it('draws a bar with the daily mean and a whisker for every day with prices', async () => {
    at();
    const card = await renderHeatmap();

    const bars = Array.from(card.querySelectorAll<HTMLElement>('.price-daybar'));
    expect(bars).toHaveLength(3);
    // Heute: Mittel 10,1 ct, Min −4,2, Max 31 auf der Skala −4,2 bis 30: die Spitze ist abgeschnitten
    expect(bars[0]!.querySelector('.price-daybar-value')).toHaveTextContent('10,1');
    expect(bars[0]!.querySelector('.price-daybar-range')).toHaveAttribute('data-clipped');
    expect(bars[0]!.querySelector<HTMLElement>('.price-daybar-range')!.style.left).toBe('0%');
    expect(bars[1]!.querySelector('.price-daybar-value')).toHaveTextContent('12,5');
    expect(bars[1]!.querySelector('.price-daybar-range')).not.toHaveAttribute('data-clipped');
    // 15.12. ohne Preise: kein Balken
    expect(bars[2]!.children).toHaveLength(0);
  });

  it('lists mean, minimum and maximum per day in the hidden table', async () => {
    at();
    const card = await renderHeatmap();

    const table = within(card).getByRole('table', { name: 'Börsenstrompreise je Tag' });
    expect(Array.from(table.querySelectorAll('tbody tr')).map((row) => Array.from(row.querySelectorAll('td')).map((cell) => cell.textContent))).toEqual([
      ['Heute, Do., 17.12.', '−4,2 ct/kWh', '31,0 ct/kWh', '10,1 ct/kWh'],
      ['Mi., 16.12.', '12,5 ct/kWh', '12,5 ct/kWh', '12,5 ct/kWh'],
    ]);
  });

  it('adds the typical day below the heatmap', async () => {
    at();
    const card = await renderHeatmap();

    expect(await within(card).findByRole('img', { name: /Typischer Tag im Mittel der letzten 3 Tage: am günstigsten um 13:15 Uhr mit 4,2 ct\/kWh/ })).toBeInTheDocument();
    const table = within(card).getByRole('table', { name: 'Typischer Tag: Preis zur vollen Stunde' });
    expect(within(table).getAllByRole('row')).toHaveLength(25);
    expect(Array.from(table.querySelectorAll('tbody tr')[2]!.querySelectorAll('td')).map((cell) => cell.textContent)).toEqual(['02:00', '12,5', '–']);
    expect(within(card).getByText('Mittel der 3 Tage')).toBeInTheDocument();
  });
});

describe('PriceHeatmap sun marks', () => {
  it('marks the quarter hours with much local solar power and explains the dot', async () => {
    at();
    const card = await renderHeatmap();

    const marked = Array.from(card.querySelectorAll<HTMLElement>('.price-cells .price-sun')).map((cell) => `${cell.dataset.day}/${cell.dataset.slot}`);
    expect(marked).toEqual(['0/47', '0/48', '0/49', '0/50', '0/51', '0/52', '0/53']);
    expect(within(card).getByText('Sonnenstrom in Schwabmünchen über 50 % des Tagesmaximums (Schätzung)')).toBeInTheDocument();
    expect(within(card).getByText(/Ein Punkt im Feld heißt:.*mehr als 50 % ihrer höchsten Leistung an diesem Tag/)).toBeInTheDocument();
  });

  it('can be switched off', async () => {
    at();
    const card = await renderHeatmap();

    fireEvent.click(within(card).getByRole('checkbox', { name: 'Sonnenstunden in Schwabmünchen markieren' }));

    expect(card.querySelectorAll('.price-cells .price-sun')).toHaveLength(0);
    expect(within(card).queryByText(/Sonnenstrom in Schwabmünchen über/)).toBeNull();
    expect(within(card).getByRole('checkbox', { name: 'Sonnenstunden in Schwabmünchen markieren' })).not.toBeChecked();
  });

  it('offers no switch without any estimate', async () => {
    at();
    const card = await renderHeatmap({
      '/api/grid/prices': { ...gridPrices, days: gridPrices.days.map((day) => ({ ...day, sunSlots: [], sunHours: [] })) },
    });

    expect(within(card).queryByRole('checkbox')).toBeNull();
    expect(card.querySelectorAll('.price-sun')).toHaveLength(0);
  });
});

describe('PriceHeatmap tooltip', () => {
  const grid = (): HTMLElement => screen.getByRole('img', { name: /Börsenstrompreise je/ });

  it('carries the key message in its label and can be focused', async () => {
    at();
    await renderHeatmap();

    expect(grid()).toHaveAccessibleName(/im Mittel 11,3 ct\/kWh, günstigste Stunde 6,5 ct\/kWh am Do\., 17\.12\., 13–14 Uhr/);
    expect(grid()).toHaveAttribute('tabindex', '0');
    expect(grid()).toHaveAccessibleDescription(/mit den Pfeiltasten wählen/);
  });

  it('opens on tap, stays after the finger leaves and closes for the mouse', async () => {
    at();
    const card = await renderHeatmap();
    const cell = card.querySelector('[data-day="2"][data-slot="10"]') as Element;

    fireEvent.pointerDown(cell, { pointerType: 'touch' });
    const tip = card.querySelector('.price-tip') as HTMLElement;
    expect(tip).toHaveTextContent('Di., 15.12., 02:30 Uhrkein Wert');
    expect(tip).not.toHaveAttribute('data-below');
    expect(cell).toHaveClass('price-active');

    fireEvent.pointerLeave(grid(), { pointerType: 'touch' });
    expect(card.querySelector('.price-tip')).not.toBeNull();

    fireEvent.pointerLeave(grid(), { pointerType: 'mouse' });
    expect(card.querySelector('.price-tip')).toBeNull();
  });

  it('walks with the arrow keys from the running quarter hour and closes with Escape', async () => {
    at();
    const card = await renderHeatmap();

    fireEvent.keyDown(grid(), { key: 'ArrowRight' });
    expect(card.querySelector('.price-tip')).toHaveTextContent('Heute, Do., 17.12., 13:15 Uhr−4,2 ct/kWhviel Sonnenstrom in Schwabmünchen');
    expect(card.querySelector('.price-tip')).toHaveAttribute('data-below');

    fireEvent.keyDown(grid(), { key: 'ArrowRight' });
    fireEvent.keyDown(grid(), { key: 'ArrowDown' });
    expect(within(card).getByText('Mi., 16.12., 13:30 Uhr: 12,5 ct/kWh')).toBeInTheDocument();
    expect(card.querySelector('[data-day="1"][data-slot="54"]')).toHaveClass('price-active');

    fireEvent.keyDown(grid(), { key: 'End' });
    expect(card.querySelector('.price-tip')).toHaveTextContent('23:45 Uhr');
    fireEvent.keyDown(grid(), { key: 'x' });
    expect(card.querySelector('.price-tip')).toHaveTextContent('23:45 Uhr');

    fireEvent.keyDown(grid(), { key: 'Escape' });
    expect(card.querySelector('.price-tip')).toBeNull();
    expect(within(card).getByText(/Feld antippen, mit dem Zeiger überfahren oder mit den Pfeiltasten wählen/)).toBeInTheDocument();
  });

  it('closes when the focus leaves', async () => {
    at();
    const card = await renderHeatmap();

    fireEvent.keyDown(grid(), { key: 'ArrowDown' });
    expect(card.querySelector('.price-tip')).not.toBeNull();
    fireEvent.blur(grid());
    expect(card.querySelector('.price-tip')).toBeNull();
  });
});

describe('PriceHeatmap on a narrow screen', () => {
  function narrow(): void {
    vi.stubGlobal('matchMedia', (query: string) => ({ matches: query === '(max-width: 639px)', media: query, addEventListener: () => undefined, removeEventListener: () => undefined }));
  }

  it('sums up by hour: 24 columns with the hourly means', async () => {
    at();
    narrow();
    const card = await renderHeatmap();

    expect(screen.getByRole('img', { name: /Börsenstrompreise je Stunde vom 15\.12\. bis 17\.12\./ })).toHaveAttribute('data-view', 'hours');
    expect(card.querySelectorAll('.price-row:first-child .price-cells > [data-slot]')).toHaveLength(24);
    // 13–14 Uhr: (10 + −4,2 + 10 + 10) ÷ 4 = 6,5 ct, Stufe 5–10; 18–19 Uhr: (31 + 3 × 10) ÷ 4 = 15,3 ct
    expect(card.querySelector('[data-day="0"][data-slot="13"]')).toHaveAttribute('data-level', '2');
    expect(card.querySelector('[data-day="0"][data-slot="18"]')).toHaveAttribute('data-level', '4');
    expect(card.querySelector('[data-day="0"][data-slot="13"]')).toHaveClass('price-now');
    expect(Array.from(card.querySelectorAll<HTMLElement>('.price-cells .price-sun')).map((cell) => cell.dataset.slot)).toEqual(['12']);
    expect(within(card).getByText(/jedes Feld eine Stunde \(Mittel der vier Viertelstunden\)/)).toBeInTheDocument();
  });

  it('names the hour and its mean on tap', async () => {
    at();
    narrow();
    const card = await renderHeatmap();

    fireEvent.pointerDown(card.querySelector('[data-day="0"][data-slot="18"]') as Element, { pointerType: 'touch' });

    expect(card.querySelector('.price-tip')).toHaveTextContent('Heute, Do., 17.12., 18–19 Uhrim Mittel 15,3 ct/kWh');
    expect(within(card).getByText('Heute, Do., 17.12., 18–19 Uhr: im Mittel 15,3 ct/kWh')).toBeInTheDocument();

    fireEvent.pointerDown(card.querySelector('[data-day="2"][data-slot="3"]') as Element, { pointerType: 'touch' });
    expect(card.querySelector('.price-tip')).toHaveTextContent('Di., 15.12., 3–4 Uhrkein Wert');
  });
});

describe('TypicalDayTooltip', () => {
  it('names today and the typical price', () => {
    const { rerender } = render(
      <TypicalDayTooltip
        active
        label="13:15"
        payload={[
          { dataKey: 'typical', value: 4.2 },
          { dataKey: 'today', value: -4.2 },
        ]}
      />,
    );
    expect(screen.getByText('13:15 Uhr')).toBeInTheDocument();
    expect(screen.getByText('Heute: −4,2 ct/kWh')).toBeInTheDocument();
    expect(screen.getByText('Typisch: 4,2 ct/kWh')).toBeInTheDocument();

    rerender(<TypicalDayTooltip active label="02:00" payload={[{ dataKey: 'typical', value: 12.5 }]} />);
    expect(screen.queryByText(/Heute/)).toBeNull();

    rerender(<TypicalDayTooltip active={false} payload={[]} />);
    expect(screen.queryByText(/Uhr/)).toBeNull();
  });
});
