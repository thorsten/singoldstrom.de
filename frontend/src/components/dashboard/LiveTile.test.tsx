import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { meta, solarShare, summary } from '../../test/fixtures';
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
    expect(screen.queryByRole('link', { name: /Gedankenspiel/ })).toBeNull();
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

  it('compares the solar share of the city with Germany for the same quarter hour', () => {
    render(<LiveTile live={summary.live} solarShare={solarShare} />);

    expect(screen.getByTestId('solar-share')).toHaveTextContent(
      'Sonne deckt 38 % des Verbrauchs in Schwabmünchen, in Deutschland 24 % (Stand 13:45 Uhr).',
    );
  });

  it('never breaks the line between a share and its percent sign', () => {
    render(<LiveTile live={summary.live} solarShare={solarShare} />);

    const line = screen.getByTestId('solar-share');
    expect(within(line).getByText('38 %')).toHaveClass('whitespace-nowrap');
    expect(within(line).getByText('24 %')).toHaveClass('whitespace-nowrap');
  });

  it('shows a share above 100 % as it is', () => {
    render(<LiveTile live={summary.live} solarShare={{ ...solarShare, city: { share: 1.37 } }} />);

    expect(screen.getByTestId('solar-share')).toHaveTextContent('Sonne deckt 137 % des Verbrauchs in Schwabmünchen');
  });

  it('keeps the comparison when only one side is near zero', () => {
    render(<LiveTile live={summary.live} solarShare={{ ...solarShare, city: { share: 0.3 }, germany: { share: 0.004 } }} />);

    expect(screen.getByTestId('solar-share')).toHaveTextContent('in Deutschland 0,4 %');
  });

  it('hides the comparison at night, when both shares are below 1 %', () => {
    render(<LiveTile live={summary.live} solarShare={{ ...solarShare, city: { share: 0 }, germany: { share: 0.004 } }} />);

    expect(screen.queryByTestId('solar-share')).not.toBeInTheDocument();
  });

  it.each([
    ['no answer yet', null],
    ['no data', { ...solarShare, timestamp: null, city: null, germany: null }],
    ['no city value', { ...solarShare, city: null }],
    ['no German value', { ...solarShare, germany: null }],
  ])('hides the comparison with %s', (_name, value) => {
    render(<LiveTile live={summary.live} solarShare={value} />);

    expect(screen.queryByTestId('solar-share')).not.toBeInTheDocument();
  });

  it('reserves the lines that come with the data while it loads', () => {
    const { container } = render(<LiveTile live={null} solarSharePending metaPending />);

    // Eigenversorgung, Solaranteil, Umrechnung, CO₂
    expect(container.querySelectorAll('p[data-reserved]')).toHaveLength(4);
    for (const line of container.querySelectorAll('p[data-reserved]')) {
      expect(line).toHaveAttribute('aria-hidden', 'true');
      expect(line).toHaveClass('invisible');
    }
    // Kacheln: Beispielwerte und die Zeile „zu gestern“ halten Breite und Höhe frei
    expect(screen.getAllByText('00,0 MWh')).toHaveLength(3);
    expect(screen.getByText('+00 % zu gestern')).toHaveClass('invisible');
    expect(screen.getByTestId('live-kw')).toHaveTextContent('–');
  });

  it('drops the reserved lines once the data is there or the request failed', () => {
    const loaded = render(
      <LiveTile live={summary.live} consumption={summary.consumption} equivalents={meta.equivalents} co2={meta.co2} solarShare={solarShare} />,
    );
    expect(loaded.container.querySelector('[data-reserved]')).toBeNull();
    expect(screen.queryByText('00,0 MWh')).toBeNull();
    loaded.unmount();

    const failed = render(<LiveTile live={null} error />);
    expect(failed.container.querySelector('[data-reserved]')).toBeNull();
    expect(screen.queryByText('00,0 MWh')).toBeNull();
  });

  it('keeps the place of the conversions until the meta data is there', () => {
    const { container } = render(<LiveTile live={summary.live} consumption={summary.consumption} metaPending />);

    // Umrechnung und CO₂; Eigenversorgung steht schon da
    expect(container.querySelectorAll('p[data-reserved]')).toHaveLength(2);
    expect(screen.getByTestId('self-sufficiency')).toBeInTheDocument();
  });

  it('puts the green charging button after the tiles, where it moves nothing inside the tile', () => {
    render(<LiveTile live={summary.live} />);

    const button = screen.getByRole('link', { name: 'Jetzt grün laden' });
    const tiles = screen.getByText('Heute bisher').closest('dl');
    expect(tiles?.compareDocumentPosition(button)).toBe(Node.DOCUMENT_POSITION_FOLLOWING);
  });
});
