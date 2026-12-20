import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { meta, summary } from '../../test/fixtures';
import { LiveTile } from './LiveTile';

describe('LiveTile', () => {
  it('shows the current estimate and the day tiles', () => {
    render(<LiveTile live={summary.live} />);

    expect(screen.getByRole('heading', { name: 'Schwabmünchen erzeugt gerade' })).toBeInTheDocument();
    expect(screen.getByTestId('live-kw')).toHaveTextContent('8.412kW');
    expect(screen.getByText(/Stand 12:00 Uhr/)).toBeInTheDocument();
    expect(screen.getByText('21,0 MWh')).toBeInTheDocument();
    expect(screen.getByText('+200 % zu gestern')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Jetzt grün laden' })).toHaveAttribute('href', '/ladesaeulen');
    expect(screen.getByRole('link', { name: 'So rechnen wir' })).toHaveAttribute('href', '/methodik');
  });

  it('handles missing data', () => {
    render(<LiveTile live={{ ...summary.live, timestamp: null, yesterdayKwh: 0, todayKwhForecast: 0, greenCharging: false }} />);
    expect(screen.queryByRole('link', { name: 'Jetzt grün laden' })).not.toBeInTheDocument();

    expect(screen.queryByText(/Stand/)).not.toBeInTheDocument();
    expect(screen.queryByText(/zu gestern/)).not.toBeInTheDocument();
  });

  it('shows a decline as negative delta', () => {
    render(<LiveTile live={{ ...summary.live, todayKwhForecast: 8000 }} />);
    expect(screen.getByText('−50 % zu gestern')).toBeInTheDocument();
  });

  it('shows the current self-sufficiency and the day tile', () => {
    render(<LiveTile live={summary.live} consumption={summary.consumption} />);

    expect(screen.getByTestId('self-sufficiency')).toHaveTextContent('Das deckt gerade rund 82 % des Strombedarfs der Stadt (geschätzt)');
    expect(screen.getByRole('link', { name: /Was wäre mit mehr Sonne und Speicher/ })).toHaveAttribute('href', '/szenario');
    expect(screen.getByText('Eigenversorgung heute')).toBeInTheDocument();
    expect(screen.getByText('41 %')).toBeInTheDocument();
  });

  it('shows the day share at night and more than 100 % at noon', () => {
    const { rerender } = render(
      <LiveTile live={{ ...summary.live, currentKw: 0 }} consumption={{ ...summary.consumption, shareNow: 0 }} />,
    );
    expect(screen.getByTestId('self-sufficiency')).toHaveTextContent('Heute bisher: 41 % des Strombedarfs aus Sonnenstrom');

    rerender(<LiveTile live={summary.live} consumption={{ ...summary.consumption, shareNow: 1.37 }} />);
    expect(screen.getByTestId('self-sufficiency')).toHaveTextContent('rund 137 %');
  });

  it('hides the line without estimates', () => {
    render(<LiveTile live={summary.live} consumption={{ nowKw: 9000, shareNow: null, shareToday: null }} />);

    expect(screen.queryByTestId('self-sufficiency')).not.toBeInTheDocument();
    expect(screen.getByText('Eigenversorgung heute').nextElementSibling).toHaveTextContent('–');
  });

  it('shows the avoided CO2 only with a factor', () => {
    const { rerender } = render(<LiveTile live={summary.live} co2={meta.co2} />);
    expect(screen.getByTestId('co2-today')).toHaveTextContent(/CO₂ vermieden/);
    rerender(<LiveTile live={summary.live} co2={null} />);
    expect(screen.queryByTestId('co2-today')).not.toBeInTheDocument();
  });
});
