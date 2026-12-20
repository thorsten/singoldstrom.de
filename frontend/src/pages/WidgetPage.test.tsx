import { act, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { App, isBarePath } from '../App';
import { mockApi, now } from '../test/fixtures';

const setSearch = (search: string): void => window.history.replaceState(null, '', `/widget${search}`);

/** matchMedia whose answer can change while the page is open */
function mockSystemTheme(dark: boolean): { change: (dark: boolean) => void } {
  const listeners = new Set<(event: MediaQueryListEvent) => void>();
  let matches = dark;
  vi.stubGlobal('matchMedia', (query: string) => ({
    get matches() {
      return matches;
    },
    media: query,
    addEventListener: (_: string, listener: (event: MediaQueryListEvent) => void) => listeners.add(listener),
    removeEventListener: (_: string, listener: (event: MediaQueryListEvent) => void) => listeners.delete(listener),
  }));
  return {
    change: (next: boolean) => {
      matches = next;
      for (const listener of listeners) {
        listener({ matches: next } as MediaQueryListEvent);
      }
    },
  };
}

afterEach(() => {
  window.history.replaceState(null, '', '/');
});

describe('WidgetPage', () => {
  it('renders without header and footer', async () => {
    mockApi();
    render(<App path="/widget" />);

    expect(await screen.findByText('3.412 kW')).toBeInTheDocument();
    expect(screen.getByText('Schwabmünchen erzeugt gerade')).toBeInTheDocument();
    expect(screen.queryByRole('banner')).toBeNull();
    expect(screen.queryByRole('contentinfo')).toBeNull();
    expect(screen.queryByRole('navigation')).toBeNull();
    expect(document.title).toBe('Sonnenstrom in Schwabmünchen – Singoldstrom');
  });

  it('shows today, self-sufficiency, the time and the notice', async () => {
    mockApi();
    render(<App path="/widget" />);

    await screen.findByText('3.412 kW');
    expect(screen.getByText('Heute bisher')).toBeInTheDocument();
    expect(screen.getByText('4,2 MWh')).toBeInTheDocument();
    expect(screen.getByText('Eigenversorgung')).toBeInTheDocument();
    expect(screen.getByText('38 %')).toBeInTheDocument();
    expect(screen.getByText(/Stand 12:00 Uhr/)).toBeInTheDocument();
    expect(screen.getByText(/Schätzung · kein offizielles Angebot der Stadt/)).toBeInTheDocument();
  });

  it('links to the site in a new tab', async () => {
    mockApi();
    render(<App path="/widget" />);

    const link = await screen.findByRole('link', { name: 'singoldstrom.de' });
    expect(link).toHaveAttribute('href', 'https://singoldstrom.de');
    expect(link).toHaveAttribute('target', '_blank');
    expect(link).toHaveAttribute('rel', 'noopener noreferrer');
  });

  it('does not touch localStorage', async () => {
    // Inside a third-party iframe the storage throws
    const getItem = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new DOMException('denied', 'SecurityError');
    });
    const setItem = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new DOMException('denied', 'SecurityError');
    });
    mockApi();
    render(<App path="/widget" />);

    expect(await screen.findByText(/erzeugt gerade/)).toBeInTheDocument();
    expect(await screen.findByText('3.412 kW')).toBeInTheDocument();
    expect(getItem).not.toHaveBeenCalled();
    expect(setItem).not.toHaveBeenCalled();
  });

  it('shows dashes while loading and for missing values', async () => {
    mockApi({ '/api/now': { ...now, pvKw: null, todayKwh: null, selfSufficiencyNow: null } });
    render(<App path="/widget" />);

    expect(screen.getAllByText('–').length).toBeGreaterThan(0);
    expect(await screen.findByText(/Stand 12:00 Uhr/)).toBeInTheDocument();
    expect(screen.getAllByText('–')).toHaveLength(3);
  });

  it('shows a hint when the data cannot be loaded', async () => {
    mockApi({}, ['/api/now']);
    render(<App path="/widget" />);

    expect(await screen.findByRole('alert')).toHaveTextContent('Gerade keine Daten');
    expect(screen.getByRole('link', { name: 'singoldstrom.de' })).toBeInTheDocument();
  });

  it('takes the colour scheme from the address', async () => {
    mockApi();
    mockSystemTheme(false);
    setSearch('?theme=dunkel');
    const { unmount } = render(<App path="/widget" />);
    await screen.findByText('3.412 kW');
    expect(document.documentElement).toHaveAttribute('data-theme', 'dark');
    unmount();

    setSearch('?theme=hell');
    mockSystemTheme(true);
    render(<App path="/widget" />);
    await screen.findByText('3.412 kW');
    expect(document.documentElement).toHaveAttribute('data-theme', 'light');
  });

  it('follows the system in auto mode, also when it changes', async () => {
    mockApi();
    const system = mockSystemTheme(true);
    setSearch('?theme=unsinn');
    render(<App path="/widget" />);
    await screen.findByText('3.412 kW');
    expect(document.documentElement).toHaveAttribute('data-theme', 'dark');

    act(() => system.change(false));
    expect(document.documentElement).toHaveAttribute('data-theme', 'light');
  });

  it('ignores system changes with a fixed scheme', async () => {
    mockApi();
    const system = mockSystemTheme(false);
    setSearch('?theme=hell');
    render(<App path="/widget" />);
    await screen.findByText('3.412 kW');

    act(() => system.change(true));
    expect(document.documentElement).toHaveAttribute('data-theme', 'light');
  });

  it('reloads every five minutes', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const fetchMock = mockApi();
    render(<App path="/widget" />);
    await screen.findByText('3.412 kW');
    expect(fetchMock).toHaveBeenCalledTimes(1);

    await act(async () => {
      await vi.advanceTimersByTimeAsync(5 * 60 * 1000);
    });
    expect(fetchMock).toHaveBeenCalledTimes(2);
  });
});

describe('isBarePath', () => {
  it('knows the views without shell and service worker', () => {
    expect(isBarePath('/widget')).toBe(true);
    expect(isBarePath('/widget/')).toBe(true);
    expect(isBarePath('/kiosk')).toBe(true);
    expect(isBarePath('/')).toBe(false);
    expect(isBarePath('/einbetten')).toBe(false);
  });
});
