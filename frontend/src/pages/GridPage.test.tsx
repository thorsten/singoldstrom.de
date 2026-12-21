import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { GridPage } from './GridPage';
import { gridFrequency, gridMix, mockApi, summary } from '../test/fixtures';

describe('GridPage', () => {
  it('shows frequency, power mix and price history', async () => {
    mockApi();
    render(<App path="/netz" />);

    expect(document.title).toBe('Stromnetz – Singoldstrom');
    expect(screen.getByRole('heading', { level: 1, name: 'Stromnetz' })).toBeInTheDocument();

    const frequency = await screen.findByRole('region', { name: 'Netzfrequenz' });
    expect(within(frequency).getByText('50,012')).toBeInTheDocument();
    expect(within(frequency).getByText(/Stand 12:01:07 Uhr/)).toBeInTheDocument();
    expect(within(frequency).getByText(/zwei bis drei Minuten/)).toBeInTheDocument();
    expect(within(frequency).queryByText('Daten verzögert')).toBeNull();
    expect(within(frequency).getByRole('img', { name: 'Netzfrequenz 50,012 Hertz, 12 Millihertz über dem Sollwert' })).toBeInTheDocument();

    const mix = await screen.findByRole('region', { name: 'Strommix Deutschland' });
    expect(within(mix).getByRole('img', { name: /Strommix Deutschland: Sonne 10 %, Wasser 2,0 %, Wind 40 %/ })).toBeInTheDocument();
    expect(within(mix).getByText(/Stand 11:15 Uhr/)).toBeInTheDocument();
    expect(within(mix).getByText(/60 % der Erzeugung sind erneuerbar/)).toBeInTheDocument();
    expect(within(mix).getByText(/Schwabmünchen deckt gerade rund 82 % seines Bedarfs aus Sonne/)).toBeInTheDocument();

    const prices = await screen.findByRole('region', { name: 'Börsenstrompreise der letzten 30 Tage' });
    expect(within(prices).getByRole('img', { name: /Börsenstrompreise je Viertelstunde vom 15\.12\. bis 17\.12\./ })).toBeInTheDocument();
    const table = within(prices).getByRole('table', { name: 'Börsenstrompreise je Tag' });
    // Kopfzeile und die zwei Tage mit Preisen; der Tag ohne Preise fehlt
    expect(within(table).getAllByRole('row')).toHaveLength(3);
    expect(within(table).getByText('−4,2 ct/kWh')).toBeInTheDocument();
    expect(within(prices).getByText(/ohne Steuern, Umlagen und Netzentgelte/)).toBeInTheDocument();
  });

  it('colours by fixed steps and explains the scale in text and legend alike', async () => {
    mockApi();
    render(<App path="/netz" />);
    const prices = await screen.findByRole('region', { name: 'Börsenstrompreise der letzten 30 Tage' });

    expect(within(prices).getByText(/Grün sind negative und sehr günstige Preise, Blaugrau der mittlere Bereich, Orange bis Rot/)).toBeInTheDocument();
    const legend = within(prices).getByRole('list', { name: 'Legende' });
    expect(within(legend).getAllByRole('listitem').map((item) => item.textContent)).toEqual([
      'unter 0 ct',
      '0–5 ct',
      '5–10 ct',
      '10–15 ct',
      '15–20 ct',
      '20–30 ct',
      'ab 30 ct',
      'kein Wert',
      'jetzt',
      'Sonnenstrom in Schwabmünchen über 50 % des Tagesmaximums (Schätzung)',
    ]);
    // 17.12.: −4,2 ct um 13:15 Uhr, 31 ct um 18:00 Uhr, 10 ct sonst, 02:00 Uhr ohne Wert
    expect(prices.querySelector('[data-day="0"][data-slot="53"]')).toHaveAttribute('data-level', '0');
    expect(prices.querySelector('[data-day="0"][data-slot="72"]')).toHaveAttribute('data-level', '6');
    expect(prices.querySelector('[data-day="0"][data-slot="0"]')).toHaveAttribute('data-level', '3');
    expect(prices.querySelector('[data-day="0"][data-slot="8"]')).toHaveClass('score-none');
  });

  it('names day, time and price of the cell under the pointer', async () => {
    mockApi();
    render(<App path="/netz" />);
    const prices = await screen.findByRole('region', { name: 'Börsenstrompreise der letzten 30 Tage' });
    const cell = prices.querySelector('[data-day="0"][data-slot="53"]');
    expect(cell).not.toBeNull();

    fireEvent.pointerOver(cell as Element);

    expect(within(prices).getByText('Heute, Do., 17.12., 13:15 Uhr: −4,2 ct/kWh, viel Sonnenstrom in Schwabmünchen')).toBeInTheDocument();

    fireEvent.pointerOver(prices.querySelector('[data-day="0"][data-slot="8"]') as Element);
    expect(within(prices).getByText('Heute, Do., 17.12., 02:00 Uhr: kein Wert')).toBeInTheDocument();
  });

  it('shows gauge, bar and legend at their final size while the data loads', () => {
    // Antworten, die nie kommen: Der Ladezustand bleibt stehen
    vi.stubGlobal('fetch', vi.fn(() => new Promise<Response>(() => undefined)));
    render(<GridPage />);

    const frequency = screen.getByRole('region', { name: 'Netzfrequenz' });
    expect(within(frequency).getByText('Netzfrequenz wird geladen …')).toBeInTheDocument();
    // Tacho ohne Nadel in derselben Größe wie der spätere
    expect(frequency.querySelector('svg[viewBox="0 0 200 122"]')).not.toBeNull();
    expect(within(frequency).getByText('–')).toBeInTheDocument();

    const mix = screen.getByRole('region', { name: 'Strommix Deutschland' });
    expect(within(mix).getByText('Strommix wird geladen …')).toBeInTheDocument();
    expect(mix.querySelectorAll('ul.invisible li')).toHaveLength(7);
    // Platz für den Vergleich mit der Stadt, bis feststeht, ob er erscheint
    expect(mix.querySelector('p.invisible')).toHaveTextContent(/Zum Vergleich/);

    const prices = screen.getByRole('region', { name: 'Börsenstrompreise der letzten 30 Tage' });
    expect(within(prices).getByRole('status')).toHaveClass('min-h-[36rem]');
  });

  it('drops the placeholders once the data is there', async () => {
    mockApi();
    render(<GridPage />);

    const mix = screen.getByRole('region', { name: 'Strommix Deutschland' });
    expect(await within(mix).findByText(/Stand 11:15 Uhr/)).toBeInTheDocument();
    expect(await within(mix).findByText(/Schwabmünchen deckt gerade rund 82 %/)).toBeInTheDocument();
    expect(mix.querySelector('.invisible')).toBeNull();
    expect(await screen.findByText('50,012')).toBeInTheDocument();
    expect(screen.queryByText('Netzfrequenz wird geladen …')).toBeNull();
  });

  it('keeps the other cards when the frequency fails', async () => {
    mockApi({}, ['/api/grid/frequency']);
    render(<App path="/netz" />);

    expect(await screen.findByText(/Netzfrequenz ist gerade nicht verfügbar/)).toBeInTheDocument();
    expect(await screen.findByRole('region', { name: 'Strommix Deutschland' })).toBeInTheDocument();
    expect(await screen.findByRole('region', { name: 'Börsenstrompreise der letzten 30 Tage' })).toBeInTheDocument();
  });

  it('marks delayed frequency data and a value below the nominal frequency', async () => {
    mockApi({ '/api/grid/frequency': { ...gridFrequency, hz: 49.97, deviationMhz: -30, ageSeconds: 400 } });
    render(<App path="/netz" />);

    expect(await screen.findByText('Daten verzögert')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Netzfrequenz 49,970 Hertz, 30 Millihertz unter dem Sollwert' })).toBeInTheDocument();
  });

  it('says so when the mix has no data', async () => {
    mockApi({ '/api/grid/mix': { ...gridMix, timestamp: null, totalMw: null, renewableShare: null, groups: [] } });
    render(<App path="/netz" />);

    const mix = await screen.findByRole('region', { name: 'Strommix Deutschland' });
    expect(within(mix).getByText('Gerade keine Daten.')).toBeInTheDocument();
  });

  it('leaves out the local value when it is unknown', async () => {
    mockApi({ '/api/summary': { ...summary, consumption: { nowKw: null, shareNow: null, shareToday: null } } });
    render(<App path="/netz" />);

    const mix = await screen.findByRole('region', { name: 'Strommix Deutschland' });
    expect(within(mix).queryByText(/Schwabmünchen deckt/)).toBeNull();
  });

  it('says so when there are no prices', async () => {
    mockApi({ '/api/grid/prices': { unit: 'ct/kWh', from: '2026-12-15', to: '2026-12-17', min: null, max: null, steps: [0, 5, 10, 15, 20, 30], summary: { average: null, cheapestHour: null, dearestHour: null, negativeHours: 0 }, typicalDay: { slots: [], today: [] }, sun: { threshold: 0.5 }, days: [], attribution: '' } });
    render(<App path="/netz" />);

    expect(await screen.findByText('Noch keine Preise.')).toBeInTheDocument();
  });
});
