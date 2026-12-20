import { act, render, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { CityMix } from '../../api/types';
import { cityMix, mockApi } from '../../test/fixtures';
import { CityMixCard } from './CityMixCard';

const show = async (data: CityMix = cityMix): Promise<HTMLElement> => {
  mockApi({ '/api/mix': data });
  render(<CityMixCard />);
  await screen.findByRole('heading', { name: 'Strommix der Stadt' });
  return screen.getByRole('region', { name: 'Strommix der Stadt' });
};

describe('CityMixCard', () => {
  it('shows the installed capacity by kind as one bar with shares', async () => {
    const card = await show();

    const bar = within(card).getByRole('img', { name: /Installierte Leistung nach Art/ });
    expect(bar).toHaveAccessibleName(
      'Installierte Leistung nach Art: Sonne 82 %, Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas) 0,2 %, Kraft-Wärme-Kopplung (Erdgas) 18 %',
    );
    expect(bar.querySelectorAll('[data-segment]')).toHaveLength(3);
    expect(card).toHaveTextContent('2.100 Anlagen · 23,5 MW');
    expect(card).toHaveTextContent('19 Anlagen · 5.000 kW');
    expect(card).toHaveTextContent('1 Anlage · 50 kW');
  });

  it('counts a small group without its capacity', async () => {
    const card = await show();

    expect(card).toHaveTextContent('Wasserkraft: 2 Anlagen, zu wenige für eine Leistungsangabe.');
    expect(card.querySelector('[data-segment="hydro"]')).toBeNull();
  });

  it('lists the energy carriers of the combined heat and power units by count only', async () => {
    const card = await show();

    expect(card).toHaveTextContent('Kraft-Wärme-Kopplung (Erdgas), Anlagen nach Energieträger: 18 Erdgas, 1 andere Gase.');
    expect(card).toHaveTextContent('Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas), Anlagen nach Energieträger: 1 Klärgas.');
  });

  it('shows fossil combined heat and power as its own category with the note and without a live value', async () => {
    const card = await show();

    expect(within(card).getByTestId('chp-fossil-note')).toHaveTextContent(
      'Kraft-Wärme-Kopplung (Erdgas): Erzeugt vor allem Strom und Wärme für den Eigenbedarf von Betrieben und Einrichtungen. Sie zählt nicht als erneuerbar und geht weder in die Live-Werte noch in die Eigenversorgungsquote oder das vermiedene CO₂ ein.',
    );
    expect(card).toHaveTextContent('Erneuerbar sind 23,6 MW der installierten Leistung (83 %).');
    expect(card.querySelector('[data-segment="chp-fossil"]')).not.toBeNull();
  });

  it('leaves the fossil note and the renewable share out when everything is renewable', async () => {
    const card = await show({
      ...cityMix,
      renewableKw: 23550,
      renewableShare: 1,
      groups: cityMix.groups.filter((group) => group.renewable),
    });

    expect(within(card).queryByTestId('chp-fossil-note')).toBeNull();
    expect(card).not.toHaveTextContent('Erneuerbar sind');
  });

  it('puts the current solar estimate next to the installed capacity', async () => {
    const card = await show();

    expect(card).toHaveTextContent(
      'Die Sonne liefert gerade rund 3.525 kW, das sind 15 % der installierten Solarleistung (geschätzt).',
    );
    expect(card).toHaveTextContent(
      'Für Kraft-Wärme-Kopplung gibt es keine Live-Werte. Gezeigt ist die installierte Leistung, nicht die Erzeugung.',
    );
    expect(card).toHaveTextContent('Stand des Marktstammdatenregisters: 17.12.2026');
  });

  it('names the live estimate for hydropower and stops saying there is none', async () => {
    const card = await show({ ...cityMix, hydroNowKw: 1840 });

    expect(card).toHaveTextContent('Die Wasserkraft liefert gerade rund 1.840 kW');
    expect(card).toHaveTextContent('Für Kraft-Wärme-Kopplung gibt es keine Live-Werte.');
    expect(card).not.toHaveTextContent('Für Wasserkraft und Kraft-Wärme-Kopplung');
  });

  it('keeps the old note while hydropower has no live value', async () => {
    const card = await show({ ...cityMix, hydroNowKw: null });

    expect(card).toHaveTextContent('Für Wasserkraft und Kraft-Wärme-Kopplung gibt es keine Live-Werte.');
    expect(card).not.toHaveTextContent('Die Wasserkraft liefert gerade');
  });

  it('leaves the live sentence out without a current estimate', async () => {
    const card = await show({ ...cityMix, solarNowKw: null, solarNowShareOfCapacity: null });

    expect(card).not.toHaveTextContent('Die Sonne liefert gerade');
  });

  it('has a table with every group', async () => {
    const card = await show();

    const rows = within(within(card).getByRole('table')).getAllByRole('row');
    expect(rows).toHaveLength(5);
    expect(rows[1]).toHaveTextContent('Sonneerneuerbar2.10023,5 MW82 %');
    expect(rows[2]).toHaveTextContent('Wasserkrafterneuerbar2––');
    expect(rows[3]).toHaveTextContent('Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas)erneuerbar150 kW0,2 %');
    expect(rows[4]).toHaveTextContent('Kraft-Wärme-Kopplung (Erdgas)fossil195.000 kW18 %');
  });

  it('says one unit in the singular', async () => {
    const card = await show({
      ...cityMix,
      groups: [...cityMix.groups, { key: 'wind', label: 'Wind', renewable: true, units: 1, kw: null, share: null }],
    });

    expect(card).toHaveTextContent('Wind: 1 Anlage, zu wenige für eine Leistungsangabe.');
  });

  it('renders nothing on error, without groups or while loading', async () => {
    const failing = mockApi({}, ['/api/mix']);
    const { container, unmount } = render(<CityMixCard />);
    expect(container).toBeEmptyDOMElement();
    await waitFor(() => expect(failing).toHaveBeenCalledTimes(1));
    await act(async () => {
      await Promise.resolve();
    });
    expect(container).toBeEmptyDOMElement();
    unmount();

    const empty = mockApi({ '/api/mix': { ...cityMix, groups: [], totalKw: 0, asOf: null } });
    const second = render(<CityMixCard />);
    await waitFor(() => expect(empty).toHaveBeenCalledTimes(1));
    await act(async () => {
      await new Promise((resolve) => setTimeout(resolve, 0));
    });
    expect(second.container).toBeEmptyDOMElement();
  });

  it('leaves the register date out when no import is known', async () => {
    const card = await show({ ...cityMix, asOf: null });

    expect(card).not.toHaveTextContent('Stand des Marktstammdatenregisters');
  });
});
