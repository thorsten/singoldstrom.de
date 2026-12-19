import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { chargingStations } from '../../test/fixtures';
import { ChargingTeaser } from './ChargingTeaser';

describe('ChargingTeaser', () => {
  it('sums up the stations and links the charging page', () => {
    const { container } = render(<ChargingTeaser stations={chargingStations} />);

    expect(screen.getByRole('heading', { name: 'Ladesäulen' })).toBeInTheDocument();
    expect(screen.getByText('3 Standorte mit 7 Ladepunkten im Umkreis von 5 km, davon 4 Schnellladepunkte.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Karte und Liste ansehen' })).toHaveAttribute('href', '/ladesaeulen');
    // Old links to /#ladesaeulen still land here
    expect(container.querySelector('#ladesaeulen')).not.toBeNull();
  });
});
