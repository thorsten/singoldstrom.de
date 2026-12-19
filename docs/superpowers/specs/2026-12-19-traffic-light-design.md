# Stromampel – Entwurf

Stand: 19.12.2026. Gehört zu Phase 6 „Strom und Markt“ in `docs/PLAN.md` (Teil Stromampel), letzter offener Teil.

## Ziel

Bürgerinnen und Bürger sehen in „Beste Zeit für Strom“, wie die offizielle Stromampel von Energy-Charts
(Fraunhofer ISE) für heute steht: jetzt und als Verlauf über den Tag. Sie ergänzt die eigene Bewertung aus Preis,
Erneuerbaren-Anteil und Solarprognose um ein bekanntes, externes Signal, inklusive regionaler Netzengpässe.

Erfolgskriterien:

- In der Spalte „Heute“ steht, wie die Ampel gerade steht, als Text und Farbe.
- Ein Band zeigt die Ampel je Viertelstunde für den ganzen Tag, auf derselben Achse wie das Stundenband.
- Die Stundentabelle nennt die Ampel je Stunde als Wort.
- Fällt der Abruf aus, fehlt nur die Ampel; Preise, Anteile und der Rest der Karte bleiben unberührt.

## Entscheidungen

| Frage | Entscheidung |
|-------|--------------|
| Heute oder morgen | Nur heute. `/signal` liefert nur den laufenden Tag (geprüft am 18.12. und 19.12.2026). Der Plan-Punkt „für morgen“ ist damit so nicht umsetzbar; Entscheidung des Betreibers vom 19.12.2026 |
| Eigene Ampel für morgen aus Preis und PV | Nein. Das Stundenband zeigt das schon, und eine selbst gebaute Ampel wäre mit der offiziellen verwechselbar |
| Regional oder bundesweit | Regional mit Postleitzahl 86830, dann meldet die API zusätzlich Netzengpässe in der Region |
| Eigener Endpoint `/api/signal` | Nein (YAGNI). Die Ampel kommt in `/api/best-times`. Ein eigener Endpoint folgt erst mit Widget oder Home-Assistant-Sensor |
| Live-Kachel im Hero | Keine Ampel dort, sonst doppelt |
| Lizenz | `/signal` hat kein Lizenzfeld. Laut Plan CC BY 4.0, Namensnennung Energy-Charts / Fraunhofer ISE (steht schon im Footer). Keine Prüfung pro Antwort möglich |

## Datenquelle

`GET https://api.energy-charts.info/signal?country=de&postal_code=86830`

Beispielantwort vom 19.12.2026 liegt als `tests/Fixtures/energy-charts/signal.json`: 96 Viertelstunden
(`unix_seconds`, Schrittweite 900 s, lokaler Tag 00:00–23:45), dazu `share` (Erneuerbaren-Anteil in Prozent),
`signal`, `substitute`, `deprecated`. Rate-Limit etwa 20 Anfragen pro Minute.

Werte von `signal` laut API-Dokumentation:

| Wert | Bedeutung | `light` in der API |
|------|-----------|--------------------|
| 2 | Grün: hoher Erneuerbaren-Anteil | `green` |
| 1 | Gelb: durchschnittlich | `yellow` |
| 0 | Rot: niedriger Erneuerbaren-Anteil | `red` |
| -1 | Rot wegen Netzengpass in der Region (nur mit Postleitzahl) | `congestion` |

Andere Werte werden verworfen. `share` wird nicht gespeichert (der Anteil kommt weiter aus `/ren_share_forecast`),
`substitute` und `deprecated` werden ignoriert. Die Fixture enthält nur Grün; die anderen Werte decken Tests mit
abgewandelten Kopien ab.

### Konfiguration (`config/packages/singoldstrom.yaml`)

```yaml
# Postleitzahl für die Stromampel (regionale Netzengpässe)
app.best_times.postal_code: '86830'
```

## Datenmodell

`GridSignal` (Tabelle `grid_signal`, eine Zeile je Viertelstunde in UTC) bekommt eine Spalte:

| Spalte | Typ | Inhalt |
|--------|-----|--------|
| `traffic_light` | `SMALLINT NULL` | Rohwert -1 bis 2 |

Dazu `recordTrafficLight(int $light, DateTimeImmutable $at)` und eine Migration. Aufräumen nach
`retention_days` gilt automatisch mit.

## Backend

- **`EnergyChartsClient::trafficLights(string $postalCode)`**: `array<int, int>` (Unix-Zeit => Wert), nur Werte von
  -1 bis 2. Fehlerbehandlung wie bei den anderen Pfaden (HTTP-Fehler, 429 mit `Retry-After`, fehlende Felder).
- **`GridSignalUpdater`**: holt bei jedem fälligen Abruf (alle `refresh_hours` bzw. nach `publish_hour`) nach Preisen
  und Anteilen zusätzlich die Ampel. Der Ampel-Abruf hat ein eigenes `try/catch`: Fällt er aus, werden Preise und
  Anteile trotzdem gespeichert, die Meldung lautet `grid signals updated, traffic light failed: …`. Zeilen, die es nur
  wegen der Ampel gibt, legt der Upsert wie bei Preisen und Anteilen an.
- **`BestTimesProvider`**: liest die Ampelwerte des Tages mit.
  - Pro Tag `trafficLight`: Liste `{ start, light }` je Viertelstunde mit Wert, chronologisch. Für morgen immer leer.
  - Pro Stunde `trafficLight`: der schlechteste Wert der Viertelstunden dieser Stunde, Rangfolge
    `congestion` < `red` < `yellow` < `green`; `null`, wenn keine Viertelstunde einen Wert hat.

### Endpoint `GET /api/best-times` (erweitert, abwärtskompatibel)

```json
{
  "days": [
    {
      "date": "2026-12-19",
      "trafficLight": [{ "start": "2026-12-19T00:00:00+01:00", "light": "green" }],
      "hours": [{ "start": "2026-12-19T00:00:00+01:00", "trafficLight": "green" }]
    }
  ]
}
```

(Nur die neuen Felder gezeigt.) Welcher Wert „jetzt“ gilt, bestimmt das Frontend aus der Liste und der aktuellen
Zeit, wie beim vorhandenen „jetzt“-Marker.

## Frontend

Nur in der Spalte „Heute“ von `BestTimesCard`, nur wenn `trafficLight` nicht leer ist:

1. **Status-Zeile** in der Textzeile der Spalte (zweite Subgrid-Zeile, damit die Bänder beider Tage auf gleicher Höhe
   bleiben), Punkt in Ampelfarbe plus Text (nie nur Farbe):
   - `green`: „Stromampel jetzt: Grün – viel Ökostrom im Netz“
   - `yellow`: „Stromampel jetzt: Gelb – durchschnittlich“
   - `red`: „Stromampel jetzt: Rot – wenig Ökostrom, Verbrauch möglichst verschieben“
   - `congestion`: „Stromampel jetzt: Rot – Netzengpass in der Region“
   - Kein Wert für die aktuelle Viertelstunde: Zeile entfällt.
2. **Ampelband** unter dem Stundenband und über der Achsenbeschriftung: vier Felder je Stunde (96, am Tag der
   Zeitumstellung 92 oder 100), gleiche Achse 0–24, vergangene Viertelstunden abgeschwächt wie beim Stundenband. Fehlende Viertelstunden schraffiert (`score-none`).
   `congestion` in der Farbe von Rot. Beschriftung „Stromampel (Fraunhofer ISE)“. Das Band ist `aria-hidden`; die
   Text-Alternative ist die Tabelle.
3. **Stundentabelle**: neue Spalte „Ampel“ mit dem Stundenwert als Wort („grün“, „gelb“, „rot“, „Netzengpass“,
   „–“ ohne Wert). Nur für heute; für morgen entfällt die Spalte.

Farben (neue Tokens, in `app.css` und `docs/DESIGN.md`), mindestens 3:1 gegen `surface` und `track`:

| Token | Hell | Dunkel |
|-------|------|--------|
| `signal-green` | `#5E8A1A` | `#ABC950` |
| `signal-yellow` | `#B07D00` | `#F2C14E` |
| `signal-red` | `#C93A32` | `#F0716A` |

`/ueber`: kurzer Absatz, was die Ampel bedeutet, dass sie von Energy-Charts / Fraunhofer ISE stammt, regional für
86830 abgefragt wird und es sie nur für den laufenden Tag gibt.

## Fehlerfälle

| Fall | Verhalten |
|------|-----------|
| `/signal` nicht erreichbar, 429 oder kaputte Antwort | Preise und Anteile gespeichert, Meldung `grid signals updated, traffic light failed: …`, nächster fälliger Abruf versucht es erneut |
| Keine Ampelwerte für heute | `trafficLight: []`, Status-Zeile, Band und Tabellenspalte entfallen |
| Lücken im Tag | Band schraffiert, Stundenwert aus den vorhandenen Viertelstunden, ohne Werte `null` |
| Unbekannter `signal`-Wert | Viertelstunde verworfen |

Keine eigene Monitoring-Mail: Die Ampel ist eine Zusatzinformation.

## Tests

- Unit `EnergyChartsClient`: echte Fixture `signal.json`, ungültige Werte verworfen, fehlende Felder, HTTP 429.
- Unit `GridSignalUpdater`: Ampel wird gespeichert; Ampel-Abruf fällt aus, Preise und Anteile bleiben, Meldung stimmt.
- Unit `BestTimesProvider`: Viertelstunden-Liste, schlechtester Wert je Stunde, Stunde ohne Werte `null`, morgen leer.
- Functional `/api/best-times` mit Ampeldaten (HTTP gemockt).
- Frontend: Status-Zeile für alle vier Werte und ohne aktuellen Wert, Band mit Lücken, Tabellenspalte nur heute,
  Karte ohne Ampeldaten unverändert.
- Abdeckung bleibt in Backend und Frontend über 80 %.

## Nicht Teil dieses Entwurfs

- Ampel für morgen (API liefert sie nicht)
- Endpoint `/api/signal`, Widget, Home-Assistant-Sensor
- Ampel in der Live-Kachel
- Einfluss der Ampel auf die Fenster-Bewertung von „Beste Zeit für Strom“
