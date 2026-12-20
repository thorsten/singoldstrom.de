import { useState } from 'react';
import { CopyButton } from '../components/common/CopyButton';
import { KIOSK_SECONDS, SLIDE_KEYS } from '../lib/kioskParams';
import { ProsePage } from './ProsePage';

/** Derselbe Satz steht in der Datenschutzerklärung */
export const EMBED_PRIVACY_NOTICE =
  'Beim Laden des Widgets fragt der Browser Ihrer Besucher singoldstrom.de an. Dabei fällt die IP-Adresse im Server-Log an, sonst nichts; es gibt keine Cookies.';

const THEMES = [
  { key: 'auto', label: 'Automatisch' },
  { key: 'hell', label: 'Hell' },
  { key: 'dunkel', label: 'Dunkel' },
] as const;
type ThemeKey = (typeof THEMES)[number]['key'];

const SIZES = [
  { label: '320 × 200', width: '320', height: '200' },
  { label: '400 × 240', width: '400', height: '240' },
  { label: 'volle Breite × 220', width: '100%', height: '220' },
] as const;

const TITLE = 'Sonnenstrom in Schwabmünchen';

const KIOSK_PARAMETERS = [
  {
    name: 'sekunden',
    text: `Dauer je Ansicht in Sekunden, von ${KIOSK_SECONDS.min} bis ${KIOSK_SECONDS.max}. Standard: ${KIOSK_SECONDS.fallback}.`,
  },
  {
    name: 'ansichten',
    text: `Auswahl und Reihenfolge der Ansichten, mit Komma getrennt: ${SLIDE_KEYS.join(', ')}. Standard: alle.`,
  },
  { name: 'theme', text: 'Farbschema: hell, dunkel oder auto (folgt dem Gerät). Standard: auto.' },
];

export function EmbedPage() {
  const [theme, setTheme] = useState<ThemeKey>('auto');
  const [sizeLabel, setSizeLabel] = useState<string>(SIZES[0].label);
  const size = SIZES.find((candidate) => candidate.label === sizeLabel) ?? SIZES[0];
  const path = theme === 'auto' ? '/widget' : `/widget?theme=${theme}`;
  const code = `<iframe src="https://singoldstrom.de${path}" title="${TITLE}" width="${size.width}" height="${size.height}" loading="lazy" style="border:0"></iframe>`;

  return (
    <ProsePage title="Einbetten und Kiosk">
      <p>
        Das Widget zeigt, wie viel Sonnenstrom Schwabmünchen gerade erzeugt. Sie können es in jede Website einbetten, zum
        Beispiel in die Seite eines Vereins, einer Schule oder eines Betriebs.
      </p>

      <section aria-labelledby="embed-options">
        <h2 id="embed-options">Widget einbetten</h2>
        <fieldset>
          <legend className="font-semibold">Farbschema</legend>
          <div className="mt-1 flex flex-wrap gap-x-5 gap-y-1">
            {THEMES.map((option) => (
              <label key={option.key} className="inline-flex min-h-11 cursor-pointer items-center gap-2">
                <input type="radio" name="embed-theme" checked={theme === option.key} onChange={() => setTheme(option.key)} className="h-4 w-4" />
                {option.label}
              </label>
            ))}
          </div>
        </fieldset>
        <p>
          <label>
            <span className="font-semibold">Größe</span>{' '}
            <select
              value={sizeLabel}
              onChange={(event) => setSizeLabel(event.target.value)}
              className="ml-2 min-h-11 rounded-tile border border-line bg-surface px-3"
            >
              {SIZES.map((option) => (
                <option key={option.label}>{option.label}</option>
              ))}
            </select>
          </label>
        </p>
        <div className="overflow-x-auto rounded-tile border border-line p-3">
          <iframe src={path} title={TITLE} width={size.width} height={size.height} loading="lazy" style={{ border: 0 }} />
        </div>
        <pre data-testid="embed-code" tabIndex={0} className="overflow-x-auto whitespace-pre-wrap break-all rounded-tile bg-track p-4 text-sm">
          {code}
        </pre>
        <p>
          <CopyButton text={code} />
        </p>
        <p>
          Hinweis für Ihre eigene Datenschutzerklärung: {EMBED_PRIVACY_NOTICE} Das Widget ist eine Schätzung und kein
          offizielles Angebot der Stadt.
        </p>
      </section>

      <section aria-labelledby="embed-kiosk">
        <h2 id="embed-kiosk">Kiosk-Modus</h2>
        <p>
          Für einen Bildschirm im Rathaus, in der Stadthalle oder in einer Schule: eine Vollbildansicht, die ohne Bedienung
          läuft und ihre Ansichten von selbst wechselt.
        </p>
        <p>
          <a href="/kiosk">Kiosk-Modus öffnen</a>
        </p>
        <table className="w-full text-left text-sm">
          <caption className="sr-only">Parameter des Kiosk-Modus</caption>
          <thead>
            <tr>
              <th scope="col" className="py-1 pr-4">
                Parameter
              </th>
              <th scope="col" className="py-1">
                Bedeutung
              </th>
            </tr>
          </thead>
          <tbody>
            {KIOSK_PARAMETERS.map((parameter) => (
              <tr key={parameter.name} className="border-t border-line align-top">
                <th scope="row" className="py-2 pr-4 font-mono font-normal">
                  {parameter.name}
                </th>
                <td className="py-2">{parameter.text}</td>
              </tr>
            ))}
          </tbody>
        </table>
        <p>
          Beispiel: <code>https://singoldstrom.de/kiosk?sekunden=20&amp;ansichten=jetzt,kurve,mix&amp;theme=dunkel</code>
        </p>
      </section>
    </ProsePage>
  );
}
