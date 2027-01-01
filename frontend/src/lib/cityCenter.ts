/** Stadtmitte [Breite, Länge] aus der HTML-Hülle (<html data-center="…">, app.city.latitude und app.city.longitude) */
export function cityCenter(): [number, number] {
  const [latitude = 0, longitude = 0] = (document.documentElement.dataset.center ?? '').split(',').map(Number);
  return [latitude, longitude];
}

/** Bereich, in dem sich die Karten verschieben lassen: rund 9 km nach Norden und Süden, 10 km nach Osten und Westen */
export function cityBounds(): [[number, number], [number, number]] {
  const [latitude, longitude] = cityCenter();
  return [
    [latitude - 0.08, longitude - 0.14],
    [latitude + 0.08, longitude + 0.14],
  ];
}
