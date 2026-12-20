import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { balcony, heatPump, mockApi } from '../test/fixtures';
import { MethodologyPage } from './MethodologyPage';

describe('MethodologyPage', () => {
  it('shows the assumptions from the API', async () => {
    mockApi();
    render(<MethodologyPage />);

    expect(screen.getByRole('status')).toHaveTextContent('Annahmen werden geladen');
    const list = await screen.findByTestId('assumptions');
    expect(screen.getByText(/vergleicht zwei wöchentliche Abzüge des Marktstammdatenregisters/)).toBeInTheDocument();
    expect(list).toHaveTextContent('Performance Ratio: 0,80');
    expect(screen.getByRole('heading', { name: 'Jahresrückblick' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Anlagenkarte' })).toBeInTheDocument();
    expect(screen.getByText(/Betreiber, deren Firmenname Namen von Personen enthält/)).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Wärmepumpen-Wetter' })).toBeInTheDocument();
    expect(await screen.findByText(/Gütegrad von 0,45/)).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Balkonkraftwerke' })).toBeInTheDocument();
    expect(list).toHaveTextContent('Süd und 30° Neigung');
    expect(list).toHaveTextContent('Faktor 1,2');
    expect(list).toHaveTextContent('Erneuerbaren-Anteil im Netz 50 %, Börsenpreis 30 %, Solarprognose 20 %');
    expect(list).toHaveTextContent('die besten 3 zusammenhängenden Stunden');
    expect(list).toHaveTextContent('Ohne Netzprognose (für morgen meist noch nicht verfügbar) zählen nur Börsenpreis und Solarprognose');
    expect(list).toHaveTextContent('Die Stromampel stammt von Energy-Charts (Fraunhofer ISE)');
    expect(list).toHaveTextContent('gibt es nur für den laufenden Tag');
    expect(list).toHaveTextContent('Hat weniger als 95 % der Erzeugung eines Tages einen Preis, gilt der Tag als unvollständig');
    expect(screen.getByRole('link', { name: 'Open-Meteo' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Satellitendaten EUMETSAT LSA SAF' })).toBeInTheDocument();
    expect(screen.getByText(/Hochnebel/)).toBeInTheDocument();
    expect(screen.getByText(/Marktstammdatenregister/, { selector: 'a' }).parentElement).toHaveTextContent('Stand 14.12.2026');
    expect(screen.getByRole('heading', { name: 'Eigenversorgung' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Anlagen der Stadt' })).toBeInTheDocument();
    expect(screen.getByText(/400 g CO₂ je kWh/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Daten' })).toHaveAttribute('href', '/daten');
    expect(screen.getByRole('heading', { name: 'Gedankenspiel' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Stromnetz' })).toBeInTheDocument();
    expect(screen.getByText(/zwei bis drei Minuten hinter der Echtzeit/)).toBeInTheDocument();
    expect(screen.getByTestId('scenario-assumptions')).toHaveTextContent('Wirkungsgrad eines vollen Lade- und Entladezyklus: 90 %');
    expect(screen.getByTestId('scenario-assumptions')).toHaveTextContent('950 kWh je kWp');
    expect(screen.getByText(/aller Anlagen in Schwabmünchen/)).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'E-Auto-Anteil' })).toBeInTheDocument();
    expect(screen.getByText(/Plug-in-Hybride/)).toBeInTheDocument();
    expect(screen.getByText(/Pkw mit Elektroantrieb/, { selector: 'a' }).parentElement).toHaveTextContent('Stand 01.12.2026');
    expect(screen.getByRole('link', { name: 'Gedankenspiel ausprobieren' })).toHaveAttribute('href', '/szenario');
    expect(screen.getByText(/nie natürliche Personen/)).toBeInTheDocument();
    expect(screen.getByTestId('equivalents')).toHaveTextContent('100 km mit dem E-Auto: 18,0 kWh – ADAC Ecotest');
    const consumption = screen.getByTestId('consumption-assumptions');
    expect(consumption).toHaveTextContent('76.500 MWh');
    expect(consumption).toHaveTextContent('Datenstand 2022');
    expect(consumption).toHaveTextContent('50 %');
    expect(consumption).toHaveTextContent('44 %');
  });

  it('explains the hydropower estimate with its assumptions', async () => {
    mockApi();
    render(<MethodologyPage />);

    expect(await screen.findByRole('heading', { name: 'Wasserkraft' })).toHaveAttribute('id', 'wasserkraft');
    const list = await screen.findByTestId('hydro-assumptions');
    expect(within(list).getByText(/4\.132 Volllaststunden/)).toBeInTheDocument();
    expect(within(list).getByText(/Türkheim \(Wertach\): Ausbauabfluss 12,0 m³\/s/)).toBeInTheDocument();
    expect(within(list).getByText(/Langerringen \(Singold\): Ausbauabfluss 1,1 m³\/s/)).toBeInTheDocument();
    expect(await screen.findByText(/weniger Anlagen und weniger Leistung \(6 Anlagen, 2\.760 kW\)/)).toBeInTheDocument();
    expect(screen.getByText(/durch Kraftwerksbetrieb beeinflusst/)).toBeInTheDocument();
  });

  it('names the GKD download as the only source of the discharge, with the required attribution', async () => {
    mockApi();
    render(<MethodologyPage />);

    const source = await screen.findByTestId('hydro-source');
    expect(source).toHaveTextContent('Datenquelle: Bayerisches Landesamt für Umwelt, www.lfu.bayern.de');
    expect(source).toHaveTextContent('CC BY 4.0');
    expect(within(source).getByRole('link', { name: 'Gewässerkundlichen Dienstes Bayern' })).toHaveAttribute('href', 'https://www.gkd.bayern.de');
    expect(document.body.innerHTML).not.toContain('hnd.bayern.de');
    expect(screen.queryByText(/einmal je Stunde/)).not.toBeInTheDocument();
  });

  it('says "1 Anlage" for a single register unit and names the uncalibrated hydropower estimate', async () => {
    const { hydro } = await import('../test/fixtures');
    mockApi({ '/api/hydro': { ...hydro, units: 1 } });
    render(<MethodologyPage />);

    expect(await screen.findByText(/weniger Anlagen und weniger Leistung \(1 Anlage, 2\.760 kW\)/)).toBeInTheDocument();
    expect(screen.getByText(/für die Wasserkraft ebenfalls, sobald die Schätzung aus den Abflusspegeln kalibriert ist/)).toBeInTheDocument();
  });

  it('labels other fallback azimuths and handles errors', async () => {
    const { meta } = await import('../test/fixtures');
    mockApi({ '/api/meta': { ...meta, assumptions: { ...meta.assumptions, fallbackAzimuth: 45 } } });
    const { unmount } = render(<MethodologyPage />);
    expect(await screen.findByTestId('assumptions')).toHaveTextContent('45° (0° = Süd)');
    unmount();

    mockApi({}, ['/api/meta']);
    render(<MethodologyPage />);
    expect(await screen.findByText('Annahmen konnten nicht geladen werden.')).toBeInTheDocument();
  });

  it('takes heat pump and balcony figures from the API', async () => {
    mockApi({
      '/api/heat-pump': { ...heatPump, assumptions: { ...heatPump.assumptions, heatingLimit: 14, indoorTemp: 21 } },
      '/api/balcony': { ...balcony, minGroup: 5 },
    });
    render(<MethodologyPage />);
    expect(await screen.findByText(/unter 14 °C zählt die Differenz zu 21 °C Raumtemperatur/)).toBeInTheDocument();
    expect(await screen.findByText(/erst ab 5 Geräten/)).toBeInTheDocument();
    expect(screen.getByText(/Ausrichtung der Anlagen zu dem Zeitpunkt, an dem die Datei erstellt wurde/)).toBeInTheDocument();
  });

  it('explains that the energy carrier decides what counts as renewable', async () => {
    mockApi();
    render(<MethodologyPage />);

    expect(screen.getByRole('heading', { name: 'Was zählt als erneuerbar?' })).toHaveAttribute('id', 'erneuerbar');
    expect(screen.getByText(/entscheidet ihr Energieträger im Marktstammdatenregister, nicht der Anlagentyp/)).toBeInTheDocument();
    const carriers = await screen.findByTestId('energy-carriers');
    expect(carriers).toHaveTextContent('Erneuerbar: Sonne, Wasser, Wind, Biomasse. Biogas, Klärgas und Deponiegas führt das Register unter Biomasse.');
    expect(carriers).toHaveTextContent('Fossil: Erdgas, Heizöl und andere Mineralölprodukte, Steinkohle, Braunkohle, nicht biogener Abfall.');
    expect(carriers).toHaveTextContent('gilt als unbekannt und zählt nicht als erneuerbar');
    expect(screen.getByText(/Fossile\s+Kraft-Wärme-Kopplung geht dort nicht ein/)).toBeInTheDocument();
    expect(screen.getByText(/Die Verbrauchs- und Quotenwerte aus dem Energienutzungsplan zählen ebenfalls nur regenerative Erzeugung/)).toBeInTheDocument();
    expect(await screen.findByText(/Strom aus\s+Erdgas-Blockheizkraftwerken ist darin nicht enthalten/)).toBeInTheDocument();
  });

  it('explains the city mix and its protection rule', async () => {
    mockApi();
    render(<MethodologyPage />);

    expect(screen.getByRole('heading', { name: 'Strommix der Stadt' })).toBeInTheDocument();
    expect(screen.getByText(/installierte Leistung, nicht die Erzeugung/)).toBeInTheDocument();
    expect(screen.getByText(/Gibt es von einer Art weniger als drei Anlagen/)).toBeInTheDocument();
    expect(screen.getByText(/Energieträger werden nur gezählt/)).toBeInTheDocument();
    expect(screen.getByText(/Summe abzüglich der Punkte auf der Anlagenkarte/)).toBeInTheDocument();
  });

  it('explains the imagined wind turbine of the scenario', async () => {
    mockApi();
    render(<MethodologyPage />);

    const list = await screen.findByTestId('scenario-assumptions');
    expect(list).toHaveTextContent('Gedachtes Windrad: 5,5 MW Nennleistung, 160 m Nabenhöhe');
    expect(list).toHaveTextContent('Leistung ab 3 m/s, Nennleistung ab 11 m/s, Abschaltung ab 25 m/s');
    expect(list).toHaveTextContent('Pauschaler Abschlag: 15 %');
    expect(list).toHaveTextContent('Für das Wetterjahr 2025 ergibt das Modell rund 1.292 Volllaststunden je Windrad. Das ist vorsichtig gerechnet.');
    expect(screen.getByText(/In Schwabmünchen steht kein Windrad/)).toBeInTheDocument();
    expect(screen.getByText(/keine Planungsgrundlage/)).toBeInTheDocument();
  });
});
