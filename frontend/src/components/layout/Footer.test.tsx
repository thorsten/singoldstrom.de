import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Footer } from './Footer';

describe('Footer', () => {
  it('shows the data status when given', () => {
    render(<Footer dataStatus="MaStR-Stand: 14.12.2026" />);
    expect(screen.getByTestId('data-status')).toHaveTextContent('MaStR-Stand: 14.12.2026');
  });

  it('lists all sources', () => {
    render(<Footer />);
    for (const source of ['Marktstammdatenregister', 'Ladesäulenregister', 'Open-Meteo.com', 'EUMETSAT LSA SAF', 'Energienutzungsplan Lech-Wertach', 'BDEW']) {
      expect(screen.getByRole('link', { name: source })).toBeInTheDocument();
    }
    expect(screen.queryByTestId('data-status')).not.toBeInTheDocument();
  });

  it('names no gauge data: none is used', () => {
    render(<Footer />);
    expect(screen.queryByText('Pegeldaten:')).not.toBeInTheDocument();
    expect(document.body.innerHTML).not.toContain('hnd.bayern.de');
    expect(document.body.innerHTML).not.toContain('gkd.bayern.de');
  });

  it('credits the KBA for the electric car share', () => {
    render(<Footer />);
    const kba = screen.getByText(/Kraftfahrt-Bundesamt/).closest('li');
    expect(kba).toHaveTextContent('Pkw mit Elektroantrieb (Gemeinden)');
    expect(kba).toHaveTextContent('eigene Darstellung');
    expect(screen.getByRole('link', { name: 'Datenlizenz by-2-0' })).toHaveAttribute('href', 'https://www.govdata.de/dl-de/by-2-0');
  });

  it('names the sources of prices and renewable share', () => {
    render(<Footer />);
    const prices = screen.getByText(/SMARD\.de/).closest('li');
    expect(prices?.querySelector('a')).toHaveAttribute('href', 'https://www.energy-charts.info');
    expect(prices).toHaveTextContent('Energy-Charts');
  });

  it('links the licences and marks the register data as changed', () => {
    render(<Footer />);
    for (const link of screen.getAllByRole('link', { name: 'dl-de/by-2-0' })) {
      expect(link).toHaveAttribute('href', 'https://www.govdata.de/dl-de/by-2-0');
    }
    expect(screen.getByRole('link', { name: 'Marktstammdatenregister' }).closest('li')).toHaveTextContent('Daten verändert');
    const charging = screen.getByRole('link', { name: 'Ladesäulenregister' }).closest('li');
    expect(charging).toHaveTextContent('Daten verändert');
    expect(charging?.querySelector('a[href="https://creativecommons.org/licenses/by/4.0/deed.de"]')).toHaveTextContent('CC BY 4.0');
  });

  it('names the live charging source with all licences', () => {
    render(<Footer />);
    const item = screen.getByText('Ladesäulen-Status:').closest('li');
    expect(item?.querySelector('a[href="https://www.mobidata-bw.de/dataset/e-ladesaulen"]')).toHaveTextContent('MobiData BW');
    expect(item?.querySelector('a[href="https://www.govdata.de/dl-de/by-2-0"]')).toHaveTextContent('dl-de/by-2-0');
    expect(item).toHaveTextContent('Eco-Movement, CC BY 4.0');
    expect(item).toHaveTextContent('EWE, CC0');
  });

  it('lists extra sources when given', () => {
    render(<Footer extraSources={<li>CO₂-Faktor: Umweltbundesamt</li>} />);
    expect(screen.getByText('CO₂-Faktor: Umweltbundesamt')).toBeInTheDocument();
  });

  it('links the status page', () => {
    render(<Footer />);
    expect(screen.getByRole('link', { name: 'Status' })).toHaveAttribute('href', '/status');
  });

  it('links the data downloads', () => {
    render(<Footer />);
    expect(screen.getByRole('link', { name: 'Daten' })).toHaveAttribute('href', '/daten');
  });

  it('no longer links an easy language page', () => {
    render(<Footer />);
    expect(screen.queryByRole('link', { name: 'Leichte Sprache' })).not.toBeInTheDocument();
  });

  it('links the year review', () => {
    render(<Footer />);
    expect(screen.getByRole('link', { name: 'Jahresrückblick' })).toHaveAttribute('href', '/rueckblick');
  });

  it('names the temperature as an Open-Meteo source', () => {
    render(<Footer />);
    expect(screen.getByText(/Einstrahlung und Temperatur/)).toBeInTheDocument();
  });

  it('links the about and the methodology page separately', () => {
    render(<Footer />);
    expect(screen.getByRole('link', { name: 'Über das Projekt' })).toHaveAttribute('href', '/ueber');
    expect(screen.getByRole('link', { name: 'Methodik' })).toHaveAttribute('href', '/methodik');
  });

  it('groups the links and keeps the legal pages', () => {
    render(<Footer />);
    for (const group of ['Entdecken', 'Projekt', 'Rechtliches', 'Quellen']) {
      expect(screen.getByRole('heading', { name: group })).toBeInTheDocument();
    }
    expect(screen.getByRole('link', { name: 'Impressum' })).toHaveAttribute('href', '/impressum');
    expect(screen.getByRole('link', { name: 'Datenschutz' })).toHaveAttribute('href', '/datenschutz');
  });

  it('links the plant map', () => {
    render(<Footer />);
    expect(screen.getByRole('link', { name: 'Anlagenkarte' })).toHaveAttribute('href', '/karte');
    expect(screen.getByRole('link', { name: 'Stromnetz' })).toHaveAttribute('href', '/netz');
  });

  it('links the developer page in the project group', () => {
    render(<Footer />);
    expect(screen.getByRole('link', { name: 'API und Home Assistant' })).toHaveAttribute('href', '/entwickler');
  });

  it('names the source of grid frequency and power mix', () => {
    render(<Footer />);
    expect(screen.getByText('Netzfrequenz und Strommix:')).toBeInTheDocument();
    const grid = screen.getByText('Netzfrequenz und Strommix:').closest('li');
    expect(grid).toHaveTextContent('Energy-Charts / Fraunhofer ISE, CC BY 4.0');
    expect(grid?.querySelector('a')).toHaveAttribute('href', 'https://www.energy-charts.info');
  });

  it('leaves the source code link to the about page', () => {
    render(<Footer />);
    expect(screen.queryByRole('link', { name: 'Quellcode auf GitHub' })).not.toBeInTheDocument();
  });
});
