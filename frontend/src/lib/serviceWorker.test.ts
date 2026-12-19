import { afterEach, describe, expect, it, vi } from 'vitest';
import { registerServiceWorker } from './serviceWorker';

const fakeNavigator = (register: ReturnType<typeof vi.fn>): Navigator => ({ serviceWorker: { register } }) as unknown as Navigator;

describe('registerServiceWorker', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('registers /sw.js once the page has loaded', () => {
    const register = vi.fn().mockResolvedValue({});
    registerServiceWorker(true, fakeNavigator(register));
    expect(register).not.toHaveBeenCalled();

    window.dispatchEvent(new Event('load'));
    expect(register).toHaveBeenCalledWith('/sw.js');
  });

  it('does nothing when disabled', () => {
    const register = vi.fn().mockResolvedValue({});
    registerServiceWorker(false, fakeNavigator(register));
    window.dispatchEvent(new Event('load'));
    expect(register).not.toHaveBeenCalled();
  });

  it('does nothing without service worker support', () => {
    const listener = vi.spyOn(window, 'addEventListener');
    registerServiceWorker(true, {} as Navigator);
    expect(listener).not.toHaveBeenCalled();
  });

  it('swallows a failed registration', async () => {
    const register = vi.fn().mockRejectedValue(new Error('blocked'));
    registerServiceWorker(true, fakeNavigator(register));
    window.dispatchEvent(new Event('load'));
    await expect(register.mock.results[0]?.value).rejects.toThrow('blocked');
  });
});
