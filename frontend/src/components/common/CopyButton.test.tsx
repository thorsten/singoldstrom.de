import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { CopyButton } from './CopyButton';

afterEach(() => {
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

describe('CopyButton', () => {
  it('copies the text and confirms it', async () => {
    const user = userEvent.setup();
    const writeText = vi.spyOn(navigator.clipboard, 'writeText').mockResolvedValue();
    render(<CopyButton text="abc" />);

    expect(screen.queryByRole('status')).toBeNull();
    await user.click(screen.getByRole('button', { name: 'Kopieren' }));

    expect(writeText).toHaveBeenCalledWith('abc');
    expect(await screen.findByRole('status')).toHaveTextContent('Kopiert.');
  });

  it('asks to copy by hand when the browser refuses', async () => {
    const user = userEvent.setup();
    vi.spyOn(navigator.clipboard, 'writeText').mockRejectedValue(new Error('denied'));
    render(<CopyButton text="abc" />);

    await user.click(screen.getByRole('button', { name: 'Kopieren' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Bitte den Text markieren und von Hand kopieren.');
  });

  it('asks to copy by hand when there is no clipboard at all', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('navigator', {});
    render(<CopyButton text="abc" />);

    await user.click(screen.getByRole('button', { name: 'Kopieren' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Bitte den Text markieren und von Hand kopieren.');
  });
});
