# SingoldStrom – Design

Referenz-Entwurf: https://claude.ai/artifact/TqMYX26Dc2648xqXcpntz9 (Design-Canvas „SingoldStrom Layout“,
Artboards „Dashboard – hell“ und „Dashboard – dunkel“).
Diese Datei ist die verbindliche Grundlage für das Tailwind-Theme und die React-Komponenten.

## Charakter
Farbwelt der Stadt Schwabmünchen (schwabmuenchen.de): Königsblau als tragende Farbe, Petrol und Hellgrün
aus dem Stadtlogo als Akzente. Seriös wie ein Stadtwerk-Dashboard, mit einer dunkelblauen Kopfzone und der
großen Live-Zahl. Hellgrün `#ABC950` ist das einzige laute Element und steht immer für „Sonne / jetzt /
grün laden / schnell“. Keine Verläufe als Flächenfüller (außer der Fläche unter der Tageskurve), keine Emojis.

**Wichtig:** Kein Stadtwappen, kein Stadtlogo. Im Footer steht immer „Ein privates Projekt aus
Schwabmünchen – kein offizielles Angebot der Stadt Schwabmünchen.“ Die Farben anzulehnen ist in Ordnung,
der Eindruck einer offiziellen Seite nicht.

## Stadtfarben (Quelle: schwabmuenchen.de)
| Name           | Wert      |
|----------------|-----------|
| Königsblau     | `#273C82` (Primärfarbe der Stadtseite) |
| Blau dunkel    | `#004D8A` |
| Blau           | `#0A69CE` |
| Petrol         | `#007976` (auch im Logo) |
| Hellgrün       | `#ABC950` (Logo-Akzent) |

## Theme-Tokens (Tailwind v4 `@theme` + CSS-Variablen, Umschaltung per `data-theme` auf `<html>`)

| Token            | Hell      | Dunkel    | Verwendung |
|------------------|-----------|-----------|------------|
| `page`           | `#F4F6FA` | `#0B1330` | Seitenhintergrund |
| `surface`        | `#FFFFFF` | `#131E45` | Karten |
| `card-line`      | transparent | `#22305E` | Kartenrand (dunkel statt Schatten) |
| `line`           | `#DCE1EC` | `#2A3A70` | Rahmen, Trennlinien, Outline-Buttons |
| `track`          | `#E9EDF5` | `#1C2854` | Fortschritts-Hintergrund, Hinweis-Pill |
| `text`           | `#121A33` | `#E8ECF7` | Haupttext |
| `muted`          | `#4A5570` | `#A9B3CF` | Sekundärtext (AA-konform) |
| `hero`           | `#1B2A5E` | `#070E26` | Header, Hero, Footer |
| `hero-card`      | `#26387A` | `#131E45` | Kacheln im Hero |
| `hero-chart`     | `#22336F` | `#101A3D` | Chart-Karte im Hero |
| `hero-line`      | `#3A4D92` | `#24336A` | Gitterlinien, Rahmen im Hero |
| `hero-muted`     | `#C2CBE6` | `#A9B3CF` | Sekundärtext im Hero/Footer |
| `hero-de-solar`  | `#F47230` | `#F47230` | Tageskurve: dünne Linie „Solar Deutschland“ (Strich 9 4) |
| `hero-de-load`   | `#38BDF8` | `#38BDF8` | Tageskurve: dünne Linie „Last Deutschland“ (Strich 1 4, gepunktet) |
| `sun`            | `#ABC950` | `#ABC950` | Live-Punkt, Heute-Kurve, laufendes Jahr, Schnellladen. **Nie als Text auf hellem Grund** |
| `bar`            | `#273C82` | `#5B7BD8` | Balken Zubau |
| `teal`           | `#007976` | `#3FB3AE` | Fortschrittsbalken Ortsteile |
| `delta`          | `#007976` | `#5CC7C2` | Zubau-Texte unter KPIs |
| `normal`         | `#0A69CE` | `#4C9BEF` | Normalladen (Karte) |
| `normal-soft`    | `#DCEAFB` | `#1B3263` | Badge Normalladen |
| `fast-soft`      | `#E4EFBF` | `#2F3D1E` | Badge Schnellladen |
| `hint`           | `#EEF4D9` | `#1E2A1C` | Hinweisband „grün laden“ |
| `hint-icon`      | `#4F6B12` | `#ABC950` | Icon im Hinweisband |
| `hint-text`      | `#3C4A2A` | `#CBD6B4` | Text im Hinweisband |
| `score-1` … `score-5` | `#D7E6E5` `#B0CECC` `#86B4B1` `#569895` `#007976` | `#1A3758` `#22506A` `#2A6C7E` `#348D94` `#3FB3AE` | Stundenband „Beste Zeit für Strom“: `teal` in OKLab zur Fläche gemischt (18/36/55/76/100 %), Helligkeit gleichmäßig gestuft; nie als Textfarbe |
| `signal-green`, `signal-yellow`, `signal-red` | `#5E8A1A` `#B07D00` `#C93A32` | `#ABC950` `#F2C14E` `#F0716A` | Stromampel (Energy-Charts) in „Beste Zeit für Strom“; mindestens 3:1 gegen `surface` und `track`; Netzengpass in `signal-red`; nie ohne Text daneben |
| `usage-fast`     | `#5E8A1A` | `#8AAB35` | Linie „Schnell“ im Diagramm „Auslastung nach Tageszeit“; `sun` ist als Linie auf hellem Grund zu blass (1,9:1). Mit `normal` gegen Farbfehlsichtigkeit geprüft, mindestens 3:1 gegen `surface` |
| `live-free`, `live-busy` | `#5E8A1A` `#B07D00` | `#BBF7D0` `#FED7AA` | Rand der Ladesäulen-Marker auf `/ladesaeulen` (frei, belegt; sonst `muted`); im Dunkeln heller als die Füllungen `sun` und `normal`, mindestens 3:1 gegen `surface`; Bedeutung steht zusätzlich als Text in den Details |
| `price-0` … `price-6` | `#ABC950` `#DBF2A8` `#C6D0E4` `#848DA0` `#CC8A1E` `#B8522A` `#8D0018` | `#ABC950` `#4A661C` `#283964` `#5C668D` `#CC9718` `#C9683E` `#FC7A84` | Preis-Heatmap (`/netz`), feste Stufen unter 0 / 0–5 / 5–10 / 10–15 / 15–20 / 20–30 / ab 30 ct/kWh (Grenzen in `app.grid.price_steps`). Zweiseitig: `sun` für negativ, ein Grünton für sehr günstig, Blaugrau in der Mitte, Orange bis Rot für teuer; nie als Textfarbe. „Kein Wert“ ist schraffiert in `track` |
| `btn`            | `#273C82` | `#ABC950` | Primärbutton, aktiver Filter |
| `btn-text`       | `#FFFFFF` | `#0B1330` | Text darauf |
| `map-bg` / `map-road` / `map-river` | `#E6EAF2` / `#FFFFFF` / `#9FD0CE` | `#141F48` / `#22326A` / `#1C5560` | Kartenstil (Vektorkacheln bzw. Leaflet-Theme) |

Kartenschatten hell: `0 1px 2px rgba(18,26,51,.06), 0 8px 24px rgba(18,26,51,.07)`; dunkel: kein Schatten, dafür `card-line`.

### Dark/Light-Mode
- Standard folgt `prefers-color-scheme`. Ein Umschalter im Header (Mond/Sonne, 44 × 44 px, `aria-label`
  „Dunklen Modus einschalten“ bzw. „Hellen Modus einschalten“) überschreibt das.
- Die Wahl wird in `localStorage` gespeichert. Das ist technisch notwendig, kein Tracking, braucht keinen Consent.
- Kein Aufblitzen beim Laden: Ein kleines Inline-Script im `<head>` der Twig-Shell setzt `data-theme`, bevor React startet.
- Charts und die Karte lesen ihre Farben aus den CSS-Variablen, damit sie beim Umschalten mitwechseln.

### Diagramme
- Linien gerade von Wert zu Wert, keine Glättung. Balken mit eckigen Ecken.
- Linien haben keine Marker; ein Wert ohne Nachbarn bekommt ein Quadrat (6 px, `isolatedDot`), damit er sichtbar bleibt.

### Text und Flächen
- Angaben nie mit „·“ oder „|“ verbinden: Komma, Doppelpunkt, eigener Satz oder Abstand im Layout.
- Kacheln in einer Karte sind Flächen in `track` (`rounded-tile`), ohne Rahmen. Rahmen nur für Auswahl und Bedienelemente.
- Filter und Umschalter stehen in der Adresse (`/ladesaeulen?art=schnell&frei=1`, `/karte?ebenen=wasserkraft,wind`, `/?ausbau=gesamt`, `/?markt=jahr`); der Standard ohne Parameter.

### Preis-Heatmap: Farbskala
- Geprüft mit der Simulation nach Machado et al. (Protanopie und Deuteranopie, volle Ausprägung), Abstand ΔE in OKLab × 100
  über **alle** Paare, weil in einer Heatmap jede Stufe neben jeder liegen kann. Hell: kleinster Abstand 10,2 (`price-0`
  gegen `price-4`), benachbarte Stufen mindestens 12,5. Dunkel: kleinster Abstand 7,9 (`price-0` gegen `price-4`),
  benachbarte Stufen mindestens 9,4. Ziel ist 8; im Dunkelmodus liegt ein Paar knapp darunter, das nie direkt
  aufeinander folgt.
- Der warme Arm ist dunkler bzw. anders hell als der grüne. Das trägt die Unterscheidung bei Rot-Grün-Schwäche; deshalb
  die Werte nicht einzeln nachfärben, sondern die Skala als Ganzes neu prüfen.
- Kontrast zur Kartenfläche: hell 1,2 (`price-1`) bis 9,8 (`price-6`), dunkel 1,4 (`price-2`) bis 8,6 (`price-0`). Die
  Stufen nahe an der Fläche liegen unter 3:1; den Wert liefern deshalb immer auch der Tooltip, die Legende und die
  versteckte Tabelle. Farbe ist nie das einzige Merkmal.

## Typografie
- Überschriften und Zahlen: **Prompt** 500/600/700 (wie die Stadtseite)
- Fließtext und UI: **Nunito Sans** 400/600/700, Basis 16 px, Zeilenhöhe 1.5
- Alle Zahlen `font-variant-numeric: tabular-nums`
- Fonts selbst hosten (`@fontsource/prompt`, `@fontsource/nunito-sans`). Keine Requests an Google Fonts (Datenschutz)
- Skala: Hero-Wert 108 px (mobil 72 px) · KPI 32 px · H2 22 px · Body 16 px · Labels 13–14 px · Achsen 12 px
- Zahlenformat deutsch: `3.412 kW`, `38,6 MWp` (`Intl.NumberFormat('de-DE')`)

## Form und Raum
- Container `max-width: 1280px`, Seitenrand 32 px (mobil 16 px), mindestens so breit wie die Safe Area (`env(safe-area-inset-*)`, installierte App)
- Radien: Karten 20–24 px, innere Kacheln 14 px, Pills und Buttons voll rund
- Abstände im 4er-Raster; zwischen Sektionen 32 px, in Karten 28 px Innenabstand (unter 640 px: 20 px)
- Mobil (ab 320 px) scrollt nichts quer: Einspaltige Grids mit `grid-cols-[minmax(0,1fr)]`, breite Tabellen in `overflow-x-auto`, Umschalter-Pills mobil über die volle Breite. `html, body` haben `overflow-x: clip` nur als Netz.
- Die KPI-Reihe überlappt die dunkle Kopfzone um 40 px (negativer Margin). Das ist das prägende Detail.
- Logo: Sonne (Hellgrün) über zwei Wellen (Petrol `#3FB3AE`) plus Wortmarke „Singold**Strom**“ in Prompt, „Singold“ in 500, „Strom“ fett in 700

## Seitenaufbau (Startseite)
1. **Header** (`hero`): Logo, Pill-Navigation, Theme-Umschalter
2. **Hero** (`hero`): Live-Indikator (pulsierender Punkt, respektiert `prefers-reduced-motion`), „Schwabmünchen erzeugt gerade“, große kW-Zahl, ein Erklärsatz (keine weiteren Textzeilen), vier Kacheln (heute bisher / Prognose / gestern / Eigenversorgung heute); rechts die Tageskurve (Fläche heute, Prognose gestrichelt, Linie gestern, Marker „jetzt“)
3. **KPI-Reihe**: installierte Leistung, Anlagen, Speicher, Ladepunkte, jeweils mit dem Zubau im laufenden Jahr
4. **Hinweisband „grün laden“** mit CTA zu den Ladesäulen (nur sichtbar, wenn die Schätzung über einem Schwellwert liegt)
4b. **Beste Zeit für Strom**: Karte mit „Heute“ und „Morgen“, je das empfohlene Fenster als Text und ein Stundenband (Stufen `score-1` bis `score-5`, darunter ein Balken in `text` unter den Fensterstunden, vergangene Stunden abgeschwächt, Stunden ohne Daten schraffiert in `track`), Stundenwerte als Tabelle zum Aufklappen; für heute zusätzlich die Stromampel: Status-Zeile „Stromampel jetzt: …“ in der Textzeile, darunter ein Band aus Viertelstunden in `signal`-Farben und eine Spalte „Ampel“ in der Tabelle
4c. **Sonnenstrom am Strommarkt**: Karte mit „Marktwert heute bisher“ und „Negative Preise heute“ als große Zahlen, darunter Balken pro Tag im laufenden Monat (`bar`, heute `sun`, unvollständige Tage schraffiert in `bar`), ab zwei Monaten Daten Umschalter „Monat | Jahr“; Erklärtext zu negativen Preisen zum Aufklappen, Hinweis „Schätzung, nicht die Vergütung der Betreiber“
5. **PV-Zubau pro Jahr** (Balken `bar`, laufendes Jahr `sun`) neben **Ortsteilen** (Fortschrittsbalken `teal`)
5b. **Sonnenstrom pro Kopf**: Karte mit einer Rangliste der Gemeinden (Schwabmünchen, Bobingen, Königsbrunn, Lechfeld und direkte Nachbarn), absteigend nach kWp je Einwohner; je Zeile Rang, Name, Wert und ein waagrechter Balken auf `track` (`bar`, die eigene Stadt `sun` mit fettem Namen und `aria-current`). Zugeklappt sechs Zeilen, die eigene Stadt immer darunter (notfalls mit ihrem echten Rang auf dem letzten Platz); Outline-Button „Alle n Gemeinden zeigen“ bzw. „Weniger zeigen“ (`aria-expanded`), mobil über die volle Breite. Der Landkreis steht ohne Rang unter einer Trennlinie (`line`) als Bezugswert, darunter Quellen und Stichtage; nur ab zwei Gebieten sichtbar
7. **Footer** (`hero`): oben links Logo, Kurzbeschreibung, Hinweis „privates Projekt“; rechts drei
   Linkgruppen „Entdecken“ (Anlagenkarte, Jahresrückblick, Daten), „Projekt“ (Über das Projekt, Methodik, Status, Meine
   Anlage fehlt?) und „Rechtliches“ (Impressum, Datenschutz). Darunter, durch eine Linie (`hero-line`) getrennt, die
   Quellenangaben in kleiner Schrift, ab `md` zweispaltig, jede Zeile mit fettem Label in Weiß, danach der Datenstand.

## Textseiten
- `/ueber` „Über das Projekt“: worum es geht, dann Daten (CSV, Status), Quellcode, Über mich (mit Foto)
- `/methodik` „Methodik“: Rechenweg, Annahmen aus der Config, Grenzen, Quellen mit Datenstand. Andere Seiten verlinken
  Abschnitte per Anker (`/methodik#rekorde`, `#rueckblick`, `#waermepumpen`, `#co2`, `#anlagenkarte`)

## Seitenaufbau (Ladesäulen, `/ladesaeulen`)
1. **Kopfzone** (`hero`): „Ladesäulen in Schwabmünchen“ und ein Satz zu Umkreis und Quelle
2. **KPI-Reihe** (überlappt die Kopfzone wie auf der Startseite): Standorte, Ladepunkte, Schnellladepunkte mit Anteil
3. **Karte und Liste**: Filter-Pills (Alle / Normal / Schnell) und „Jetzt frei“, Karte links, Liste rechts (Desktop 36rem hoch), mobil untereinander.
   Listeneintrag: Leistung und Betreiber als Button, der den ganzen Eintrag als Klickfläche überdeckt; Adresse, Live-Status,
   mittlere Auslastung und Ad-hoc-Preis darunter
4. **Auslastung** (Karte, volle Breite): ein Satz je Ladeart, Liniendiagramm „Auslastung nach Tageszeit“ mit Legende über dem
   Diagramm (Schnell durchgezogen in `usage-fast`, Normal gestrichelt in `normal`), darunter Zeitraum und Quelle. Unter 14 Tagen
   Daten nur der Satz, ab wann die Auswertung erscheint
5. **E-Autos** und **Ladepunkte im Zeitverlauf** nebeneinander
6. **Hinweis „Grün laden“** (`hint`) mit Link auf „Beste Zeit für Strom“ (`/#beste-zeit`)

Responsiv: Alle Zeilen sind `flex-wrap` bzw. `grid auto-fit`. Unter etwa 900 px stapelt sich alles einspaltig,
die Karte steht vor der Liste, die Navigation bricht um.

## Seitenaufbau (Stromnetz, `/netz`): Preis-Heatmap
Karte „Börsenstrompreise der letzten 30 Tage“, von oben nach unten:
1. **Vier Kennzahlen** (Kacheln in `track`): Ø Preis, günstigste und teuerste Stunde mit Datum, Stunden mit negativem Preis
2. **Heatmap**: eine Zeile je Tag (18 px, schmal 20 px), neuester oben, Felder mit 1 px Abstand in `price-0` bis `price-6`.
   Links die Beschriftung (Sa/So fett in `text`, 6 px Abstand über jedem Sonntag), „Morgen“ als oberste Zeile, sobald
   Day-Ahead-Preise vorliegen. „Heute“ hat einen Rahmen in `text`, die laufende Viertelstunde einen Ring und die Marke
   „jetzt“. Senkrechte Hilfslinien bei 6, 12 und 18 Uhr in `surface` (3 px). Ein Punkt (3 px, `text`) markiert Felder, in
   denen die geschätzte PV-Leistung der Stadt über 50 % ihres Tagesmaximums lag (`app.grid.price_sun_threshold`, abschaltbar).
   Rechts je Tag ein Balken in `bar` für das Tagesmittel und ein Strich in `text` von Min bis Max; Spitzen über der
   Skala enden in einem Pfeil.
3. **Tooltip** am gewählten Feld (Zeiger, Antippen, Pfeiltasten; Ring in `normal`), dieselbe Aussage als Textzeile darunter
4. **Legende** mit allen Stufen, „kein Wert“ (schraffiert), „jetzt“ und dem PV-Punkt; Erklärtext zum Aufklappen („So liest man die Heatmap“)
5. **Der typische Tag**: Mittel je Viertelstunde in `muted`, heute in `teal`, eine Achse in ct/kWh

Unter 640 px fasst die Heatmap nach Stunden zusammen (24 statt 96 Spalten, Stundenmittel), rechts bleibt nur der Balken.
Die Heatmap ist `role="img"` mit der Kernaussage im `aria-label` und per Tab erreichbar; die versteckte Tabelle nennt
je Tag Minimum, Maximum und Mittel.

## Barrierefreiheit
- Kontraste WCAG AA in beiden Modi, Hellgrün nie als Textfarbe auf Weiß
- Jedes Chart bekommt `role="img"` und ein `aria-label` mit der Kernaussage, zusätzlich eine visuell versteckte Tabelle
- Farbe ist nie das einzige Merkmal: Schnell und Normal sind auch am kW-Badge unterscheidbar
- Fokus-Ring sichtbar (`outline: 2px solid` in `normal`, Offset 2 px), Touch-Ziele ≥ 44 px
