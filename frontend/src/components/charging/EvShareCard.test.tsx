import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { evShare } from '../../test/fixtures';
import { EvShareCard } from './EvShareCard';

describe('EvShareCard', () => {
  it('shows the sentence, a chart and a table per quarter', () => {
    render(<EvShareCard data={evShare} />);

    expect(screen.getByRole('heading', { name: 'E-Autos in Schwabmünchen' })).toBeInTheDocument();
    expect(screen.getByText('8,2 % der Pkw in Schwabmünchen fahren elektrisch, Anfang 2023 waren es 3,7 %.')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: /Anteil der Pkw mit Elektroantrieb/ })).toBeInTheDocument();
    const table = screen.getByRole('table', { name: /Anteil der Pkw mit Elektroantrieb je Quartal/ });
    expect(table).toHaveTextContent('Q1 2023');
    expect(table).toHaveTextContent('Q4 2026');
    expect(table).toHaveTextContent('Bobingen');
    expect(screen.getByText(/reine E-Autos, Plug-in-Hybride und Brennstoffzelle/)).toBeInTheDocument();
    expect(screen.getByText(/Stand 01\.12\.2026/)).toBeInTheDocument();
  });

  it('renders nothing without values for the city', () => {
    const { container } = render(
      <EvShareCard data={{ ...evShare, series: evShare.series.map((series) => ({ ...series, points: [] })) }} />,
    );
    expect(container).toBeEmptyDOMElement();
  });
});
