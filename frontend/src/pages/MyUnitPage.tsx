import { ProsePage } from './ProsePage';

export function MyUnitPage() {
  return (
    <ProsePage title="Meine Anlage fehlt?">
      <p>
        SingoldStrom zeigt alle Solaranlagen, die im Marktstammdatenregister (MaStR) der Bundesnetzagentur für Schwabmünchen
        eingetragen sind. Fehlt Ihre Anlage in den Zahlen, ist sie vermutlich noch nicht registriert.
      </p>
      <h2>Wer muss sich eintragen?</h2>
      <p>
        Jede Anlage, die Strom erzeugt und ans Netz angeschlossen ist, gehört ins Register: die PV-Anlage auf dem Dach genauso
        wie das Balkonkraftwerk und der Batteriespeicher. Die Frist beträgt einen Monat nach der Inbetriebnahme (§ 5
        Marktstammdatenregisterverordnung).
      </p>
      <p>
        Für Balkonkraftwerke gibt es eine vereinfachte Registrierung mit wenigen Angaben. Eine eigene Anmeldung beim
        Netzbetreiber ist dafür seit dem Solarpaket I (2024) nicht mehr nötig.
      </p>
      <h2>So geht es</h2>
      <ol className="list-decimal space-y-2 pl-6">
        <li>Im Marktstammdatenregister ein Benutzerkonto anlegen.</li>
        <li>Sich als Anlagenbetreiberin oder Anlagenbetreiber registrieren.</li>
        <li>Die Anlage mit Leistung, Inbetriebnahmedatum und Standort eintragen, bei PV auch Ausrichtung und Neigung.</li>
      </ol>
      <p>
        <a href="https://www.marktstammdatenregister.de/MaStR">Marktstammdatenregister öffnen</a>
      </p>
      <p>
        Hilfe und Anleitungen gibt es auf den Seiten der{' '}
        <a href="https://www.marktstammdatenregister.de/MaStRHilfe/index.html">MaStR-Hilfe</a>.
      </p>
      <h2>Wann taucht meine Anlage hier auf?</h2>
      <p>
        Wir laden den öffentlichen Registerauszug einmal pro Woche. Eine neue Anlage erscheint also frühestens nach dem nächsten
        Import, und nur, wenn als Standort Schwabmünchen (Gemeindeschlüssel bzw. Postleitzahl 86830) eingetragen ist. Der
        Netzbetreiber prüft die Angaben zusätzlich, das kann einige Wochen dauern.
      </p>
      <p>
        Kleine Anlagen zeigen wir nie einzeln, sondern nur in den Summen. Ihre Anlage zählt also mit, ohne dass man sie auf der
        Seite wiederfindet.
      </p>
    </ProsePage>
  );
}
