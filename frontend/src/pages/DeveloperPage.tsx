import type { OpenApiDocument } from '../api/types';
import { CopyButton } from '../components/common/CopyButton';
import { useApi } from '../hooks/useApi';
import { HOME_ASSISTANT_YAML } from '../lib/homeAssistant';
import { ProsePage } from './ProsePage';

function Endpoints() {
  const document = useApi<OpenApiDocument>('/api/openapi.json');
  if (document.status === 'error') {
    return <p role="alert">Die Liste der Endpunkte konnte nicht geladen werden.</p>;
  }
  if (document.status === 'loading') {
    return (
      <p role="status" className="text-muted">
        Endpunkte werden geladen …
      </p>
    );
  }
  const paths = Object.entries(document.data.paths).sort(([a], [b]) => a.localeCompare(b));

  return (
    <ul aria-label="Endpunkte">
      {paths.map(([path, item]) => {
        const query = (item.get?.parameters ?? []).filter((parameter) => parameter.in === 'query').map((parameter) => parameter.name);
        return (
          <li key={path}>
            {/* Pfade mit Platzhalter lassen sich so nicht aufrufen */}
            {path.includes('{') ? <code>{path}</code> : <a href={path}>{path}</a>}
            {item.get?.summary ? <>: {item.get.summary}</> : null}
            {query.length > 0 ? <> (Parameter: {query.join(', ')})</> : null}
          </li>
        );
      })}
    </ul>
  );
}

export function DeveloperPage() {
  return (
    <ProsePage title="API und Home Assistant">
      <p>
        Alle Zahlen dieser Seite gibt es auch als JSON: ohne Anmeldung, nur lesend und von jeder Website aus abrufbar. Die
        vollständige Beschreibung liegt als <a href="/api/openapi.json">OpenAPI-Beschreibung (JSON)</a> vor.
      </p>

      <section aria-labelledby="developer-endpoints">
        <h2 id="developer-endpoints">Endpunkte</h2>
        <Endpoints />
      </section>

      <section aria-labelledby="developer-rules">
        <h2 id="developer-rules">Regeln für die Nutzung</h2>
        <ul>
          <li>Die Werte sind Schätzungen, keine Messwerte.</li>
          <li>Bitte höchstens alle 5 Minuten abrufen. Öfter ändern sich die Werte nicht.</li>
          <li>
            Nennen Sie die Quelle wie im Feld <code>attribution</code> der Antwort. Die Lizenzen stehen auf der <a href="/daten">Seite „Daten“</a>.
          </li>
          <li>Felder können dazukommen. Wird eines entfernt, steht das vorher auf dieser Seite.</li>
        </ul>
      </section>

      <section aria-labelledby="developer-home-assistant">
        <h2 id="developer-home-assistant">Home Assistant</h2>
        <p>
          Diese Vorlage legt vier Sensoren an: PV-Leistung, Erzeugung heute, Eigenversorgung und Börsenpreis. Fügen Sie sie in
          die <code>configuration.yaml</code> ein und starten Sie Home Assistant neu.
        </p>
        <pre data-testid="home-assistant-yaml" tabIndex={0} className="overflow-x-auto rounded-tile bg-track p-4 text-sm">
          {HOME_ASSISTANT_YAML}
        </pre>
        <p>
          <CopyButton text={HOME_ASSISTANT_YAML} />
        </p>
      </section>
    </ProsePage>
  );
}
