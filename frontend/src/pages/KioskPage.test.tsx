import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App } from '../App';
import { bestTimes, mockApi, summary } from '../test/fixtures';

const open = (search = ''): void => {
  window.history.replaceState(null, '', `/kiosk${search}`);
  render(<App path="/kiosk" />);
};
const advance = async (seconds: number): Promise<void> => {
  await act(async () => {
    await vi.advanceTimersByTimeAsync(seconds * 1000);
  });
};
const heading = (): string => screen.getByRole('heading', { level: 1 }).textContent ?? '';
const fakeClock = (): void => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  vi.setSystemTime(new Date('2026-12-17T11:00:00Z'));
};

afterEach(() => {
  window.history.replaceState(null, '', '/');
});

describe('KioskPage', () => {
  it('shows the first slide and the footer', async () => {
    mockApi();
    open();

    expect(await screen.findByRole('heading', { level: 1, name: 'Schwabmünchen erzeugt gerade' })).toBeInTheDocument();
    expect(screen.getByText('8.412 kW')).toBeInTheDocument();
    expect(screen.getByText('singoldstrom.de')).toBeInTheDocument();
    expect(screen.getByText('Schätzung · kein offizielles Angebot der Stadt')).toBeInTheDocument();
    expect(screen.queryByRole('banner')).toBeNull();
    expect(screen.queryByRole('navigation')).toBeNull();
    expect(document.title).toBe('Kiosk – Singoldstrom');
    const dots = within(screen.getByRole('list', { name: 'Ansichten' })).getAllByRole('listitem');
    expect(dots).toHaveLength(6);
    expect(dots[0]).toHaveAttribute('aria-current', 'true');
    expect(dots[1]).not.toHaveAttribute('aria-current');
  });

  it('says from when the data is', async () => {
    mockApi();
    open('?ansichten=jetzt');

    expect(await screen.findByText(`Daten von ${(summary.live.timestamp ?? '').slice(11, 16)} Uhr`)).toBeInTheDocument();
  });

  it('rotates through the slides in the default order', async () => {
    fakeClock();
    mockApi();
    open();
    await screen.findByRole('heading', { level: 1, name: 'Schwabmünchen erzeugt gerade' });

    const seen = [heading()];
    for (let step = 0; step < 6; step += 1) {
      await advance(20);
      seen.push(heading());
    }
    expect(seen).toEqual([
      'Schwabmünchen erzeugt gerade',
      'Sonnenstrom heute',
      'Ausbau in Schwabmünchen',
      'Strommix der Stadt',
      'Beste Zeit für Strom',
      'Stromnetz',
      'Schwabmünchen erzeugt gerade',
    ]);
  });

  it('skips a slide without data', async () => {
    fakeClock();
    mockApi({}, ['/api/mix']);
    open('?sekunden=10');
    await screen.findByRole('heading', { level: 1, name: 'Schwabmünchen erzeugt gerade' });

    const seen = new Set<string>();
    for (let step = 0; step < 7; step += 1) {
      seen.add(heading());
      await advance(10);
    }
    expect(seen.has('Strommix der Stadt')).toBe(false);
    expect(seen.has('Stromnetz')).toBe(true);
    expect(within(screen.getByRole('list', { name: 'Ansichten' })).getAllByRole('listitem')).toHaveLength(5);
  });

  it('shows only the chosen slides in the chosen order', async () => {
    fakeClock();
    mockApi();
    open('?ansichten=ausbau,jetzt&sekunden=10');

    expect(await screen.findByRole('heading', { level: 1, name: 'Ausbau in Schwabmünchen' })).toBeInTheDocument();
    expect(screen.getByText('Solaranlagen')).toBeInTheDocument();
    await advance(10);
    expect(heading()).toBe('Schwabmünchen erzeugt gerade');
    await advance(10);
    expect(heading()).toBe('Ausbau in Schwabmünchen');
  });

  it('does not request what no chosen slide needs', async () => {
    const fetchMock = mockApi();
    open('?ansichten=jetzt');
    await screen.findByRole('heading', { level: 1, name: 'Schwabmünchen erzeugt gerade' });

    const urls = fetchMock.mock.calls.map(([url]) => String(url));
    expect(urls).toEqual(['/api/summary']);
  });

  it('asks for the frequency only while the grid slide is shown', async () => {
    fakeClock();
    const fetchMock = mockApi();
    const frequencyCalls = (): number => fetchMock.mock.calls.filter(([url]) => String(url) === '/api/grid/frequency').length;
    open('?ansichten=jetzt,netz&sekunden=40');
    await screen.findByRole('heading', { level: 1, name: 'Schwabmünchen erzeugt gerade' });
    expect(frequencyCalls()).toBe(0);

    await advance(40);
    expect(heading()).toBe('Stromnetz');
    expect(await screen.findByText('Netzfrequenz')).toBeInTheDocument();
    expect(await screen.findByText('Strommix Deutschland')).toBeInTheDocument();
    expect(frequencyCalls()).toBe(1);
    await advance(30);
    expect(frequencyCalls()).toBe(2);

    await advance(10);
    expect(heading()).toBe('Schwabmünchen erzeugt gerade');
    await advance(35);
    expect(frequencyCalls()).toBe(2);
  });

  it('shows the grid slide without the frequency when that fails', async () => {
    mockApi({}, ['/api/grid/frequency']);
    open('?ansichten=netz');

    expect(await screen.findByRole('heading', { level: 1, name: 'Stromnetz' })).toBeInTheDocument();
    expect(await screen.findByText('Strommix Deutschland')).toBeInTheDocument();
    expect(screen.queryByText('Netzfrequenz')).toBeNull();
  });

  it('shows the best time with the traffic light', async () => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(new Date(bestTimes.days[0]?.trafficLight[0]?.start ?? '2026-12-17T11:00:00Z'));
    mockApi();
    open('?ansichten=zeit');

    expect(await screen.findByRole('heading', { level: 1, name: 'Beste Zeit für Strom' })).toBeInTheDocument();
    expect(screen.getByTestId('kiosk-window')).toHaveTextContent(/Uhr/);
    expect(screen.getByText(/^Stromampel jetzt:/)).toBeInTheDocument();
  });

  it('keeps the last values and the slide when a reload fails', async () => {
    fakeClock();
    mockApi();
    open('?ansichten=jetzt');
    await screen.findByText('8.412 kW');

    mockApi({}, ['/api/summary']);
    await advance(5 * 60);
    expect(screen.getByText('8.412 kW')).toBeInTheDocument();
    expect(screen.getByText(/^Daten von \d\d:\d\d Uhr$/)).toBeInTheDocument();
  });

  it('says that it is loading when no slide has data', async () => {
    mockApi({}, ['/api/summary', '/api/generation', '/api/mix', '/api/best-times', '/api/grid/mix']);
    open();

    expect(screen.getByRole('status')).toHaveTextContent('Daten werden geladen …');
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 20));
    });
    expect(screen.getByRole('status')).toHaveTextContent('Daten werden geladen …');
    expect(screen.queryByRole('list', { name: 'Ansichten' })).toBeNull();
  });

  it('pauses with the space key and says so', async () => {
    fakeClock();
    mockApi();
    open('?sekunden=10');
    await screen.findByRole('heading', { level: 1, name: 'Schwabmünchen erzeugt gerade' });

    fireEvent.keyDown(window, { key: ' ' });
    expect(screen.getByText('Pause')).toBeInTheDocument();
    await advance(30);
    expect(heading()).toBe('Schwabmünchen erzeugt gerade');

    fireEvent.keyDown(window, { key: 'ArrowRight' });
    expect(heading()).toBe('Sonnenstrom heute');
  });

  it('offers fullscreen and hides the button once it is on', async () => {
    mockApi();
    const request = vi.fn(() => Promise.resolve());
    Object.defineProperty(document.documentElement, 'requestFullscreen', { configurable: true, value: request });
    open('?ansichten=jetzt');

    const button = await screen.findByRole('button', { name: 'Vollbild' });
    fireEvent.click(button);
    expect(request).toHaveBeenCalledTimes(1);

    Object.defineProperty(document, 'fullscreenElement', { configurable: true, get: () => document.documentElement });
    fireEvent(document, new Event('fullscreenchange'));
    expect(screen.queryByRole('button', { name: 'Vollbild' })).toBeNull();

    Object.defineProperty(document, 'fullscreenElement', { configurable: true, get: () => null });
    Reflect.deleteProperty(document.documentElement, 'requestFullscreen');
  });

  it('has no fullscreen button where the browser cannot do it', async () => {
    mockApi();
    open('?ansichten=jetzt');

    await screen.findByText('8.412 kW');
    expect(screen.queryByRole('button', { name: 'Vollbild' })).toBeNull();
  });

  it('hides the pointer after five seconds without movement', async () => {
    fakeClock();
    mockApi();
    open('?ansichten=jetzt');
    await screen.findByText('8.412 kW');
    const root = screen.getByTestId('kiosk');
    expect(root).not.toHaveClass('cursor-none');

    await advance(5);
    expect(root).toHaveClass('cursor-none');
    fireEvent.mouseMove(window);
    expect(root).not.toHaveClass('cursor-none');
    await advance(5);
    expect(root).toHaveClass('cursor-none');
  });

  it('keeps the screen awake where the browser can, and asks again when the tab returns', async () => {
    mockApi();
    const request = vi.fn(() => Promise.reject(new Error('not allowed')));
    Object.defineProperty(navigator, 'wakeLock', { configurable: true, value: { request } });
    open('?ansichten=jetzt');
    await screen.findByText('8.412 kW');

    expect(request).toHaveBeenCalledWith('screen');
    expect(request).toHaveBeenCalledTimes(1);
    fireEvent(document, new Event('visibilitychange'));
    expect(request).toHaveBeenCalledTimes(2);
    Reflect.deleteProperty(navigator, 'wakeLock');
  });

  it('takes the colour scheme from the address and never the storage', async () => {
    const getItem = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new DOMException('denied', 'SecurityError');
    });
    mockApi();
    open('?theme=dunkel&ansichten=jetzt');

    await screen.findByText('8.412 kW');
    expect(document.documentElement).toHaveAttribute('data-theme', 'dark');
    expect(getItem).not.toHaveBeenCalled();
  });
});
