import { ProsePage } from './ProsePage';
import portrait from '../assets/thorsten-rinne.webp';

export function AboutPage() {
  return (
    <ProsePage title="Über das Projekt">
      <p>
        Singoldstrom zeigt, wie viel Sonnenstrom die Photovoltaikanlagen in Schwabmünchen gerade erzeugen, wie schnell Solaranlagen
        und Speicher dazukommen und wo E-Autos laden können. Gemessen wird dabei nichts: Alle Werte sind Schätzungen aus
        öffentlichen Daten. Wie wir rechnen und welche Annahmen dahinterstecken, steht unter <a href="/methodik">Methodik</a>.
      </p>

      <h2>Was als erneuerbar zählt</h2>
      <p>
        Entscheidend ist der Energieträger aus dem Marktstammdatenregister, nicht der Anlagentyp. Erneuerbar sind Sonne, Wasser, Wind
        und Biomasse einschließlich Biogas, Klärgas und Deponiegas; fossil sind Erdgas, Heizöl und andere fossile Träger. Live-Werte,
        Eigenversorgungsquote, vermiedenes CO₂ und Rekorde zählen nur erneuerbare Erzeugung. Blockheizkraftwerke mit Erdgas
        (Kraft-Wärme-Kopplung) erscheinen deshalb nur im Strommix der Stadt und auf der Anlagenkarte, als eigene Kategorie mit ihrer
        installierten Leistung. Auch die Verbrauchs- und Quotenwerte aus dem Energienutzungsplan zählen nur regenerative Erzeugung.
        Mehr dazu: <a href="/methodik#erneuerbar">Was zählt als erneuerbar?</a>
      </p>

      <h2>Daten</h2>
      <p>
        Die zusammengefassten Daten gibt es als CSV unter <a href="/daten">Daten</a>, wie aktuell die Quellen sind, zeigt der{' '}
        <a href="/status">Status</a>. Die Abflusswerte für die Schätzung der Wasserkraft stammen aus dem Gewässerkundlichen Dienst Bayern
        (Datenquelle: Bayerisches Landesamt für Umwelt, <a href="https://www.lfu.bayern.de">www.lfu.bayern.de</a>, Lizenz CC BY 4.0).
        Fehlt Ihre Anlage? Unter <a href="/meine-anlage">Meine Anlage fehlt?</a> steht, wie sie ins
        Marktstammdatenregister kommt.
      </p>

      <h2>Quellcode</h2>
      <p>
        Singoldstrom ist Open Source unter der MIT-Lizenz. Der komplette Quellcode, also Datenimport, Schätzung und Oberfläche, liegt auf
        GitHub: <a href="https://github.com/thorsten/singoldstrom.de">github.com/thorsten/singoldstrom.de</a>. Fehler und Ideen gern als
        Issue oder Pull Request.
      </p>
      <p>
        Den Code habe ich mit Claude Code gebaut, einem KI-Assistenten von Anthropic fürs Programmieren. Was gebaut wird, welche
        Daten und Annahmen einfließen und was veröffentlicht wird, entscheide ich selbst.
      </p>

      <h2>Über mich</h2>
      <div className="flex flex-col items-start gap-5 sm:flex-row">
        <img
          src={portrait}
          alt="Thorsten Rinne"
          width={160}
          height={160}
          loading="lazy"
          className="m-0 size-32 shrink-0 rounded-full object-cover sm:size-40"
        />
        <p className="m-0">
          Ich bin Thorsten Rinne, wohne in Schwabmünchen und entwickle beruflich Software. Auf meinem eigenen Dach erzeugt
          eine PV-Anlage Strom, ich heize per Wärmepumpe und fahre seit 2021 rein elektrisch, und irgendwann wollte ich
          wissen, was alle Anlagen der Stadt zusammen leisten.
          Singoldstrom betreibe ich privat und ohne Werbung; Hinweise, Fehler und Ideen nehme ich gern per{' '}
          <a href="mailto:thorsten@singoldstrom.de">E-Mail</a> an.
        </p>
      </div>
    </ProsePage>
  );
}
