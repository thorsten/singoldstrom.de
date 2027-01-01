import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { meta, mockApi } from '../../test/fixtures';
import { DataStatus } from './DataStatus';

describe('DataStatus', () => {
  it('shows import times', async () => {
    mockApi();
    render(<p data-testid="status"><DataStatus /></p>);
    expect(await screen.findByText(/Datenstand: Anlagen 14\.12\.2026 und Einstrahlung 17\.12\.2026/)).toBeInTheDocument();
  });

  it('renders nothing without imports', async () => {
    const empty = { lastSuccessAt: null, lastRunAt: null, lastStatus: null };
    const fetchMock = mockApi({ '/api/meta': { ...meta, imports: { mastr: empty, charging: empty, irradiance: empty } } });
    render(<p data-testid="status"><DataStatus /></p>);
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(fetchMock).toHaveBeenCalled();
    expect(screen.getByTestId('status')).toBeEmptyDOMElement();
  });
});
