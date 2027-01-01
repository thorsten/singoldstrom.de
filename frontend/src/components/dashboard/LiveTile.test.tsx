import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { summary } from '../../test/fixtures';
import { LiveTile } from './LiveTile';

describe('LiveTile', () => {
  it('shows the current estimate and the day tiles', () => {
    render(<LiveTile live={summary.live} />);

    expect(screen.getByRole('heading', { name: 'Schwabmünchen erzeugt gerade' })).toBeInTheDocument();
    expect(screen.getByTestId('live-kw')).toHaveTextContent('8.412kW');
    expect(screen.getByText(/Stand 12:00 Uhr/)).toBeInTheDocument();
    expect(screen.getByText('21,0 MWh')).toBeInTheDocument();
    expect(screen.getByText('+200 % zu gestern')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'So rechnen wir' })).toHaveAttribute('href', '/methodik');
  });

  it('handles missing data', () => {
    render(<LiveTile live={{ ...summary.live, timestamp: null, yesterdayKwh: 0, todayKwhForecast: 0, greenCharging: false }} />);

    expect(screen.queryByText(/Stand/)).not.toBeInTheDocument();
    expect(screen.queryByText(/zu gestern/)).not.toBeInTheDocument();
  });

  it('shows a decline as negative delta', () => {
    render(<LiveTile live={{ ...summary.live, todayKwhForecast: 8000 }} />);
    expect(screen.getByText('−50 % zu gestern')).toBeInTheDocument();
  });

  it('shows the self-sufficiency of the day as a tile', () => {
    render(<LiveTile live={summary.live} consumption={summary.consumption} />);

    expect(screen.getByText('Eigenversorgung heute').nextElementSibling).toHaveTextContent('41 %');
  });

  it('shows a dash without a self-sufficiency estimate', () => {
    render(<LiveTile live={summary.live} consumption={{ nowKw: 9000, shareNow: null, shareToday: null }} />);

    expect(screen.getByText('Eigenversorgung heute').nextElementSibling).toHaveTextContent('–');
  });

  it('shows one explanatory sentence between the figure and the tiles', () => {
    const { container } = render(<LiveTile live={summary.live} consumption={summary.consumption} />);

    expect(container.querySelectorAll('section > p')).toHaveLength(3);
  });

  it('reserves the width and height of the tiles while the data loads', () => {
    render(<LiveTile live={null} />);

    expect(screen.getAllByText('00,0 MWh')).toHaveLength(3);
    expect(screen.getByText('+00 % zu gestern')).toHaveClass('invisible');
    expect(screen.getByTestId('live-kw')).toHaveTextContent('–');
  });

  it('drops the reserved values once the data is there or the request failed', () => {
    const loaded = render(<LiveTile live={summary.live} consumption={summary.consumption} />);
    expect(screen.queryByText('00,0 MWh')).toBeNull();
    loaded.unmount();

    render(<LiveTile live={null} error />);
    expect(screen.queryByText('00,0 MWh')).toBeNull();
    expect(screen.getByRole('alert')).toHaveTextContent('Die Live-Schätzung konnte nicht geladen werden.');
  });
});
