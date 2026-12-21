import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { orientation } from '../../test/fixtures';
import { comparedToSouth, OrientationCard } from './OrientationCard';

describe('comparedToSouth', () => {
  it('words the difference to the south fleet', () => {
    expect(comparedToSouth(0.92)).toBe('8 % niedriger');
    expect(comparedToSouth(1.03)).toBe('3 % höher');
    expect(comparedToSouth(1.004)).toBe('gleich hoch');
  });
});

describe('OrientationCard', () => {
  it('shows the shares and explains the wider day curve', () => {
    render(<OrientationCard data={orientation} />);

    expect(screen.getByRole('heading', { name: 'Ausrichtung der Anlagen' })).toBeInTheDocument();
    expect(screen.getByRole('img', { name: /Installierte Leistung nach Ausrichtung: Süd 59 %, Südost und Südwest 12 %, Ost, West und Ost-West 25 %/ })).toBeInTheDocument();
    expect(screen.getByText('14,8 MWp')).toBeInTheDocument();
    const text = screen.getByTestId('orientation-profile');
    expect(text).toHaveTextContent('An einem wolkenlosen 21. Juni liefern die Anlagen 13 Stunden 45 Minuten lang mindestens die Hälfte ihrer Spitzenleistung');
    expect(text).toHaveTextContent('wären es 11 Stunden 15 Minuten');
    expect(text).toHaveTextContent('Die Mittagsspitze ist 8 % niedriger, der Tagesertrag 3 % höher.');
    expect(screen.getByRole('img', { name: /Tageskurve an einem wolkenlosen 21. Juni/ })).toBeInTheDocument();
    expect(screen.getByText('Alles nach Süden (30° Neigung)')).toBeInTheDocument();
    expect(screen.getByText(/vereinfachten Modell für wolkenlosen Himmel/)).toBeInTheDocument();
    const table = screen.getByRole('table', { name: /Tageskurve an einem wolkenlosen 21. Juni/ });
    // Hourly rows only: 05:00 to 21:00
    expect(table.querySelectorAll('tbody tr')).toHaveLength(17);
    expect(table).toHaveTextContent('05:000,0 %0,0 %');
  });

  it('shows the shares alone without a profile', () => {
    render(<OrientationCard data={{ ...orientation, profile: null }} />);

    expect(screen.getByRole('heading', { name: 'Ausrichtung der Anlagen' })).toBeInTheDocument();
    expect(screen.queryByTestId('orientation-profile')).not.toBeInTheDocument();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
  });

  it('renders nothing without capacity', () => {
    const { container } = render(<OrientationCard data={{ ...orientation, totalKwp: 0 }} />);
    expect(container).toBeEmptyDOMElement();
  });
});
