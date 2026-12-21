/**
 * Antworten der API, die der Server in die HTML-Hülle der Startseite einbettet (templates/app.html.twig,
 * <script type="application/json" id="initial-data">). Schlüssel ist die Adresse, die sonst geladen würde. Damit steht
 * die Live-Kachel mit dem ersten Bild, ohne auf die API zu warten.
 */
let store: Map<string, unknown> | undefined;

function read(): Map<string, unknown> {
  const text = document.getElementById('initial-data')?.textContent;
  if (!text) {
    return new Map();
  }
  try {
    const parsed: unknown = JSON.parse(text);
    return parsed !== null && typeof parsed === 'object' ? new Map(Object.entries(parsed)) : new Map();
  } catch {
    // Kaputte Einbettung: die Seite lädt ihre Daten wie ohne
    return new Map();
  }
}

/** Eingebettete Antwort für die Adresse, sonst undefined */
export function initialData(url: string): unknown {
  store ??= read();
  return store.get(url);
}

/**
 * Verwirft die eingebettete Antwort, sobald frische Daten da sind oder die Ansicht verlassen wird: wer später auf die
 * Startseite zurückkehrt, soll nicht kurz den Stand des ersten Aufrufs sehen.
 */
export function dropInitialData(url: string): void {
  store?.delete(url);
}

/** Nur für Tests: liest die Einbettung beim nächsten Zugriff neu */
export function resetInitialData(): void {
  store = undefined;
}
