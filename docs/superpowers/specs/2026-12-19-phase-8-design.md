# Phase 8: Rahmen, Alltag, Offenheit – Entwurf

Stand: 19.12.2026. Gehört zu Phase 8 in `docs/PLAN.md`. Der Betreiber hat den Entwurf am 19.12.2026 abschnittsweise
im Chat freigegeben.

Umfang: sechs der sieben Punkte. Die **Ausschöpfung des Dachpotenzials** entfällt vorerst: Der Zahlenwert liegt
nicht vor und darf nicht geschätzt werden. Der Punkt wandert samt Quellenhinweisen und Plausibilitätswerten
(Tabelle 29 des Energienutzungsplans) nach „Ideen für später“.

Umsetzung in dieser Reihenfolge, ein Commit (bzw. eine kleine Commit-Folge) je Punkt:
1. Tageswerte → 2. Rekorde → 3. Vermiedenes CO₂ → 4. Statusseite → 5. Kalender-Abo → 6. Datendownloads →
7. Leichte Sprache.
Rekorde, CO₂ und der Download der Tageserträge bauen auf den Tageswerten auf.

## Rahmen für alle Punkte

- Keine personenbezogenen Daten, keine Einzelanlagen in Downloads oder Rekorden.
- Neue Migrationen: Versionsnummer vorher auf Kollision prüfen (zuletzt `Version20261219500000`).
- Alles im UI auf Deutsch, Schätzungen als solche gekennzeichnet; Methodik und Annahmen auf `/ueber`.
- Neue Werte und Schwellen in `config/packages/singoldstrom.yaml`, nicht im Code.
- Keine neuen Composer- oder npm-Pakete.

## 1. Tageswerte (`daily_generation`)

**Ziel:** Ein Datensatz je Tag, aus dem Rekorde, CO₂-Summen und der Download der Tageserträge mit einer kleinen
Abfrage entstehen, statt bei jedem Abruf alle 15-Minuten-Schätzungen zu lesen.

**Entity `DailyGeneration`** (Tabelle `daily_generation`):

| Feld | Typ | Bedeutung |
|---|---|---|
| `day` | `DATE_IMMUTABLE`, eindeutig | lokales Datum (Europe/Berlin) |
| `energyKwh` | float | Summe der geschätzten Erzeugung (kW × 0,25 h je 15-Minuten-Wert) |
| `peakKw` | float | höchste geschätzte Leistung |
| `peakAt` | `DATETIME_IMMUTABLE`, nullable | Zeitpunkt der Spitze (null, wenn `peakKw` = 0) |
| `greenMinutes` | int | längste zusammenhängende Phase, in der die geschätzte PV-Leistung den geschätzten Verbrauch (`ConsumptionEstimator::kw()`) erreicht oder übersteigt |
| `greenFrom`, `greenTo` | `DATETIME_IMMUTABLE`, nullable | Beginn und Ende dieser Phase |
| `corrected` | bool | mindestens ein Wert des Tages stammt aus der Satellitenkorrektur (`source` = `satellite`) |
| `updatedAt` | `DATETIME_IMMUTABLE` | letzter Neuaufbau |

**Service `DailyGenerationBuilder`:**
- `rebuild(DateTimeImmutable $localDay): ?DailyGeneration` liest die Schätzungen des Tages über
  `GenerationEstimateRepository::findBetween()` (Tagesgrenzen über `LocalTime::dayRange()`) und schreibt die Zeile
  neu (Upsert). Ohne Schätzungen wird keine Zeile angelegt bzw. eine vorhandene gelöscht.
- Grüne Phase: fehlt ein 15-Minuten-Wert, endet die Phase dort. Eine Phase endet spätestens um Mitternacht;
  sie wird nicht über Tagesgrenzen verlängert (Rekord „je Tag“).
- Sommer-/Winterzeit: Tage mit 92 bzw. 100 Werten werden normal summiert.

**Aufrufe:**
- `IrradianceUpdater::update()` baut nach dem Speichern jeden lokalen Tag neu, dessen Werte in diesem Lauf
  geschrieben wurden (Prognose und Satellitenkorrektur). Damit werden Rekorde nach einer Nachkorrektur automatisch
  neu bewertet. Ein Fehler im Builder lässt den Lauf nicht scheitern, sondern wird an die `ImportRun`-Meldung
  angehängt (wie heute bei der Satellitenkorrektur).
- Befehl `app:daily:rebuild [--from=JJJJ-MM-TT] [--to=JJJJ-MM-TT]` füllt die Historie (Standard: ab der ältesten
  Schätzung bis heute).
- Interner Endpoint `POST /api/internal/daily/rebuild` (Token, `hash_equals`, wie die übrigen internen Endpoints)
  für den einmaligen Neuaufbau auf dem Server, weil all-inkl keine Shell hat. Beide nutzen denselben Service und
  bauen in Blöcken, damit der Request auf dem Shared Hosting nicht ins Zeitlimit läuft (Parameter `from`/`to`).

**Tests:** Summe und Spitze; grüne Phase mit Lücke, bis Mitternacht, ohne grüne Phase; `corrected`; Neuaufbau
überschreibt; Tag ohne Werte; Updater ruft den Builder für die geschriebenen Tage; Befehl und Endpoint (mit und
ohne Token).

## 2. Rekorde (`/rekorde`, `GET /api/records`)

**Rekorde**, alle aus `daily_generation` per Abfrage, nichts wird gesondert gespeichert:
- ertragsreichster Tag (`energyKwh`)
- höchste geschätzte Leistung (`peakKw` mit Uhrzeit)
- längste grüne Phase (`greenMinutes` mit Von–Bis)
- Bestwerte je Monat (ertragsreichster Tag je Monat, aktuelles Jahr und Vorjahr) und je Jahr (Jahressumme und
  bester Tag)
- Meilensteine „erster Tag über X MWh“ für X aus `app.records.milestones_mwh: [50, 100, 150]`; noch nicht
  erreichte Meilensteine erscheinen als „noch nicht erreicht“

**Antwort** (Beispiel, gekürzt):

```json
{
  "bestDay": {"day": "2026-06-21", "energyKwh": 148200.0, "corrected": true},
  "peak": {"day": "2026-06-14", "kw": 18400.0, "at": "2026-06-14T13:15:00+02:00"},
  "longestGreen": {"day": "2026-05-30", "minutes": 375, "from": "…", "to": "…"},
  "months": [{"month": "2026-06", "bestDay": "2026-06-21", "energyKwh": 148200.0}],
  "years": [{"year": 2026, "energyKwh": 24100000.0, "bestDay": "2026-06-21"}],
  "milestones": [{"mwh": 50, "firstDay": "2026-03-02"}, {"mwh": 150, "firstDay": null}],
  "today": {"day": "2026-12-19", "provisional": true, "records": []},
  "co2": {"yearTonnes": 8700.0}
}
```

- Der heutige Tag zählt mit, ist aber als vorläufig markiert („vorläufig, der Tag läuft noch“). `today.records`
  nennt die Rekorde, die heute fallen (z. B. `["peak"]`).
- `co2` nur, wenn ein Faktor konfiguriert ist (siehe 3).
- `Cache-Control: public, max-age=300`.

**Frontend:** Seite `RecordsPage` unter `/rekorde`, Titel „Rekorde – Singoldstrom“. Kennzahlkarten für die drei
Hauptrekorde, Tabelle der Monatsbestwerte, Jahresübersicht, Meilensteine. Auf der Startseite ein kurzer Hinweis
mit Link, wenn heute ein Rekord fällt. Hinweis auf der Seite: Alle Werte sind Schätzungen; satellitenkorrigierte
Tage sind gekennzeichnet.

**Tests:** Rekordermittlung inkl. Gleichstand (frühester Tag gewinnt), Meilensteine erreicht/nicht erreicht,
leere Tabelle, heutiger Rekord; Seite rendert mit Daten, leer und im Fehlerfall.

## 3. Vermiedenes CO₂

**Ansatz:** Durchschnittlicher CO₂-Emissionsfaktor des deutschen Strommixes (Umweltbundesamt, „Entwicklung der
spezifischen Treibhausgas-Emissionen des deutschen Strommix“). Entscheidung des Betreibers am 19.12.2026.

**Config** `app.co2`:

```yaml
app.co2.factor_g_per_kwh: null # Wert aus der aktuellen UBA-Veröffentlichung, bis dahin ausgeblendet
app.co2.year: null
app.co2.source: 'Umweltbundesamt, Entwicklung der spezifischen Treibhausgas-Emissionen des deutschen Strommix'
app.co2.url: null
```

- Der Zahlenwert wird nicht aus dem Gedächtnis eingetragen, sondern aus der aktuellen UBA-Veröffentlichung
  abgelesen (Betreiber oder Agent mit Netzzugang) und mit Jahr eingetragen.
- `MetaProvider` liefert `co2` (Faktor, Jahr, Quelle, URL) in `/api/meta`; bei `factor_g_per_kwh: null` ist `co2`
  `null`, und das Frontend blendet alle CO₂-Angaben aus.
- Rechnung: `energyKwh × Faktor`, Ausgabe gerundet („rund 7 t“, unter 1 t in kg).
- **Anzeige:** Satz unter der Live-Zahl bzw. bei der Tageskurve („Heute rund 7 t CO₂ vermieden, geschätzt“),
  Jahressumme auf `/rekorde`.
- **`/ueber`:** Methodik (Durchschnittsfaktor, nicht der Verdrängungsmix; Eigenverbrauch und Einspeisung gleich
  behandelt; Lebenszyklus der Anlagen nicht berücksichtigt), Quelle, Jahr.
- Footer: UBA als Quelle, sobald der Faktor gesetzt ist. Zitierweise und Lizenz der UBA-Veröffentlichung vor dem
  Eintragen prüfen.

**Tests:** Meta mit und ohne Faktor; Formatierung (t/kg, Rundung); Ausblenden bei `null`.

## 4. Öffentliche Statusseite (`/status`, `GET /api/status`)

**Service `SourceStatus`** liefert je Quelle eine strukturierte Sicht. `DataHealth` nutzt dieselben Schwellen,
damit Banner „Daten veraltet“ und Statusseite einander nicht widersprechen (rot auf der Statusseite ⇔ Problem im
Banner).

| Quelle | Grundlage | Gelb | Rot |
|---|---|---|---|
| Anlagen (MaStR) | letzter `ImportRun` `mastr` | letzter Erfolg älter als `app.status.import_warn_days` (8) | älter als 14 Tage oder letzter Lauf fehlgeschlagen |
| Ladesäulen | letzter `ImportRun` `charging` | wie MaStR | wie MaStR |
| Einstrahlung | letzter `ImportRun` `irradiance` | älter als `app.status.cron_warn_minutes` (30) | älter als `app.monitoring.max_cron_age_minutes` (60) |
| Strompreise | neuester Preis in `grid_signal` | – | Preise für morgen fehlen ab `app.best_times.stale_hour` (15 Uhr) |
| E-Auto-Anteil (KBA) | letzter `ImportRun` `ev-share` | – | älter als `app.ev_share.max_age_days` oder letzter Lauf fehlgeschlagen |

Noch nie gelaufene Quellen sind grau („noch keine Daten“).

**Antwort** je Quelle: `key`, `label`, `level` (`green`/`yellow`/`red`/`unknown`), `lastSuccessAt`,
`lastRunAt`, `lastRunOk`, `dataUntil` (z. B. letzter Preis). **Das Feld `message` aus `ImportRun` wird nie
ausgegeben**, weil es Exception-Texte, Pfade oder URLs enthalten kann; ebenso keine Tokens oder Stacktraces. Ein
Test prüft das. `Cache-Control: public, max-age=60`.

**Frontend:** Seite `StatusPage`, Titel „Status – Singoldstrom“. Liste der Quellen mit Ampel (Farbe plus Text,
nicht nur Farbe), „zuletzt erfolgreich vor X“, Ergebnis des letzten Laufs, Datenstand. Verlinkt aus dem Footer
und aus dem Banner „Daten veraltet“.

**Tests:** jede Ampelstufe je Quellentyp, unbekannte Quelle, kein `message` in der Antwort, Gleichlauf mit
`DataHealth`; Seite rendert alle Stufen.

## 5. Kalender-Abo (`GET /api/best-times.ics`)

- Zeitfenster aus `BestTimesProvider::bestTimes()`: heute und morgen, morgen nur, wenn der Tag nicht `pending`
  ist.
- Je Fenster ein `VEVENT`:
  - `SUMMARY`: „Gute Zeit für Strom (Singoldstrom)“
  - `DESCRIPTION`: Durchschnittspreis bzw. Anteil Erneuerbare des Fensters, soweit vorhanden, und Link zur Seite
  - `DTSTART`/`DTEND` in UTC (`…Z`), `DTSTAMP`
  - `UID`: `<JJJJMMTT>-best-time@singoldstrom.de`, ein Ereignis je Tag. Das heutige Fenster verschiebt sich im Lauf
    des Tages; mit der Startzeit in der UID entstünden doppelte Termine
  - Tage ohne Netzdaten (weder Preis noch Erneuerbaren-Anteil) bekommen kein Ereignis
  - `TRANSP:TRANSPARENT` (blockiert keine Termine)
- Kalenderkopf: `PRODID`, `X-WR-CALNAME:Singoldstrom – grüne Stunden`, `REFRESH-INTERVAL;VALUE=DURATION:PT1H`,
  `X-PUBLISHED-TTL:PT1H`.
- **`IcsWriter`**: eigene kleine Klasse, kein Paket. CRLF, Zeilenfaltung bei 75 Oktetten (ohne UTF-8-Zeichen zu
  zerschneiden), Escaping von `\`, `;`, `,` und Zeilenumbrüchen nach RFC 5545.
- `Content-Type: text/calendar; charset=utf-8`, `Cache-Control: public, max-age=1800`.
- **Frontend:** im Abschnitt „Beste Zeit für Strom“ ein ausklappbarer Kasten „Im Kalender abonnieren“ mit
  `webcal://`-Link, Adresse zum Kopieren und je zwei bis drei Schritten für iPhone, Android (Google Kalender: Abo
  nur am Rechner per URL, danach Sync aufs Handy) und Outlook. Hinweis: Abo-Kalender aktualisieren sich je nach App
  alle paar Stunden bis einmal täglich. Ohne Konto, es wird nichts gespeichert.

**Tests:** `IcsWriter` (Faltung, Escaping, CRLF, Umlaute); Endpoint mit heute und morgen, morgen `pending`, keine
Fenster; Header; Kasten rendert und Link enthält die richtige Adresse.

## 6. Datendownloads (`/daten`, `GET /api/data/{name}.csv`)

| Datei | Spalten | Quellen und Lizenz |
|---|---|---|
| `tagesertraege.csv` | `day,energy_kwh,peak_kw,green_minutes,satellite_corrected` aus `daily_generation` | Schätzung von Singoldstrom auf Basis von MaStR (dl-de/by-2-0) und Open-Meteo (CC BY 4.0) |
| `zubau.csv` | `year,units,kwp,storage_units,storage_kwh` wie `/api/buildout` | MaStR (dl-de/by-2-0) |
| `nutzungsbereiche.csv` | `segment,units,kwp` wie `/api/segments` | MaStR (dl-de/by-2-0) |
| `e-auto-anteil.csv` | `municipality,ags,reported_at,ev_share_percent` | Kraftfahrt-Bundesamt (dl-de/by-2-0) |

- Die genauen Spalten folgen den vorhandenen Providern; ändern sich deren Felder, ändern sich die Spalten mit.
- Eigene Schätzungen und Aufbereitungen: **CC BY 4.0**, Vermerk „Singoldstrom, Daten verändert“. Die
  Ursprungslizenzen gelten weiter und stehen je Datei auf `/daten`.
- Format: UTF-8 ohne BOM, Trennzeichen Komma, Dezimalpunkt, englische Kopfzeile, RFC 4180. Keine Kommentarzeilen in
  der Datei. `/daten` erklärt kurz den Import in Excel (Daten → Aus Text/CSV).
- Header: `Content-Type: text/csv; charset=utf-8`, `Content-Disposition: attachment; filename="…"`,
  `Link: <https://creativecommons.org/licenses/by/4.0/>; rel="license"` (für die rein aus dem MaStR bzw. KBA
  stammenden Dateien der Link auf dl-de/by-2-0), `Cache-Control: public, max-age=3600`.
- Unbekannter Name → 404. Keine Einzelanlagen, auch keine städtischen.
- **Frontend:** Seite `DataPage`, Titel „Daten – Singoldstrom“, je Datei Beschreibung, Spalten, Quellen, Lizenz und
  Download-Link.

**Tests:** jede Datei (Kopfzeile, Werte, Escaping), 404, Header; Seite rendert alle Dateien mit Lizenzangaben.

## 7. Leichte Sprache (`/leichte-sprache`)

- Seite `EasyLanguagePage` auf Basis von `ProsePage`, Titel „Leichte Sprache – Singoldstrom“.
- Regeln: kurze Sätze, ein Gedanke pro Satz, aktive Sprache, schwierige Wörter erklärt, Zahlen als Ziffern,
  Mediopunkt sparsam.
- Abschnitte: Was ist Singoldstrom? · Strom von der Sonne · Was zeigt die große Zahl? · Woher kommen die Zahlen? ·
  Das ist eine Schätzung · Wann ist eine gute Zeit für Strom?
- Icons als Inline-SVG im Projekt, nichts extern geladen, mit `aria-hidden`, da der Text allein verständlich ist.
- Verlinkt im Footer und im Seitenkopf mit dem Text „Leichte Sprache“.
- Kein Prüfsiegel. Der Text ist nicht von einer Prüfgruppe gegengelesen; das bleibt ein offener Schritt des
  Betreibers in `docs/PLAN.md`.

**Tests:** Route rendert, Titel, alle Abschnitte vorhanden, Link im Footer.

## Navigation und Routen

- `/rekorde` in die Hauptnavigation (Hamburger-Menü auf dem Handy, Desktop-Navigation).
- `/status`, `/daten`, `/leichte-sprache` in den Footer; „Leichte Sprache“ zusätzlich im Seitenkopf.
- Alle neuen Seiten im `FrontendController` und in `ROUTES` (`frontend/src/App.tsx`).

## `/ueber` und PLAN.md

- `/ueber`: CO₂-Methodik und Faktor (sobald gesetzt), Definition der Rekorde und der grünen Phase, Lizenz der
  Downloads, Hinweis auf die Statusseite.
- `docs/PLAN.md`: erledigte Punkte abhaken; Dachpotenzial nach „Ideen für später“; offene Schritte des Betreibers:
  CO₂-Faktor eintragen, `daily_generation` auf dem Server einmalig über den internen Endpoint füllen, Leichte
  Sprache gegenlesen lassen.

## Tests und Abschluss

- PHPUnit und Vitest je ≥ 80 % Abdeckung; externe HTTP-Calls gemockt (Phase 8 bringt keine neuen).
- Vor jedem Commit `make precommit`, vor dem Merge `make check` und commitlint. In der Sandbox die Ersatzläufe
  (SQLite statt MariaDB, Linux-Kopie des Frontends) und ausdrücklich nennen, was nicht lief.
