/** Farbe je Energieträger; die Werte stehen als CSS-Variablen in styles/app.css (hell und dunkel) */
export const MIX_COLORS: Record<string, string> = {
  solar: 'var(--sg-mix-solar)',
  hydro: 'var(--sg-mix-hydro)',
  wind: 'var(--sg-mix-wind)',
  biomass: 'var(--sg-mix-biomass)',
  coal: 'var(--sg-mix-coal)',
  gas: 'var(--sg-mix-gas)',
  other: 'var(--sg-mix-other)',
  thermal: 'var(--sg-mix-other)',
};

export function mixColor(key: string): string {
  return MIX_COLORS[key] ?? 'var(--sg-mix-other)';
}
