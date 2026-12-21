import type { Balcony, Comparison, HeatPump, Hydro, Meta } from '../api/types';
import { AccuracySection } from '../components/methodology/AccuracySection';
import { useApi } from '../hooks/useApi';
import { formatDate, formatDateTime, formatNumber, formatPercent } from '../lib/format';
import { ProsePage } from './ProsePage';

const EQUIVALENT_LABELS: Record<string, string> = {
  household_day: 'Tagesbedarf eines Haushalts',
  ev_100km: '100 km mit dem E-Auto',
  coffee: 'eine Tasse Kaffee',
  phone_charge: 'eine Handyladung',
};

function azimuthLabel(azimuth: number): string {
  return azimuth === 0 ? 'Süd' : `${formatNumber(azimuth)}° (0° = Süd)`;
}

export function MethodologyPage() {
  const meta = useApi<Meta>('/api/meta');
  const heatPump = useApi<HeatPump>('/api/heat-pump');
  const balcony = useApi<Balcony>('/api/balcony');
  const hydro = useApi<Hydro>('/api/hydro');
  const comparison = useApi<Comparison>('/api/comparison');

  return (
    <ProsePage title="Methodik">
      <p>
        Singoldstrom schätzt, wie viel Sonnenstrom die Photovoltaikanlagen in Schwabmünchen gerade erzeugen. Gemessen wird dabei
        nichts: Die Werte sind eine Hochrechnung aus öffentlichen Daten.
      </p>

      <h2>So rechnen wir</h2>
      <ol className="list-decimal space-y-2 pl-6">
        <li>
          Aus dem Marktstammdatenregister kommen alle Solaranlagen der Stadt mit Leistung, Ausrichtung und Neigung. Anlagen in
          Planung und stillgelegte Anlagen zählen nicht mit.
        </li>
        <li>Die Anlagen werden nach Ausrichtung und Neigung zu Gruppen zusammengefasst.</li>
        <li>
          Für jede Gruppe holen wir alle 15 Minuten die Einstrahlung auf die geneigte Fläche (in W/m²) von Open-Meteo, für die
          Stadtmitte.
        </li>
        <li>
          Wettermodelle übersehen oft Nebel und Hochnebel und überschätzen dann die Einstrahlung. Deshalb ersetzen wir einmal pro
          Stunde die Werte der letzten zwei Tage durch die Einstrahlung, die Satelliten tatsächlich gemessen haben (EUMETSAT LSA
          SAF, über Open-Meteo). Die Satellitendaten kommen mit ein bis zwei Stunden Verzögerung: Die Zahl „erzeugt gerade“
          beruht auf dem Wettermodell, „Heute bisher“, „Gestern“ und der Tagesverlauf werden nachträglich korrigiert.
        </li>
        <li>
          Geschätzte Leistung = Σ installierte Leistung × Einstrahlung ÷ 1000 W/m² × Performance Ratio. Die Performance Ratio
          fasst Verluste durch Wechselrichter, Temperatur, Verschmutzung und Verschattung pauschal zusammen.
        </li>
      </ol>

      <AccuracySection />

      <h2>Annahmen</h2>
      {meta.status === 'ok' ? (
        <ul data-testid="assumptions">
          <li>Performance Ratio: {formatNumber(meta.data.assumptions.performanceRatio, 2)}</li>
          <li>
            Fehlt im Register die Ausrichtung oder Neigung, rechnen wir mit {azimuthLabel(meta.data.assumptions.fallbackAzimuth)} und{' '}
            {formatNumber(meta.data.assumptions.fallbackTilt)}° Neigung. Das betrifft{' '}
            {formatPercent(meta.data.assumptions.fallbackShare)} der installierten Leistung.
          </li>
          <li>Ost-West-Anlagen zählen je zur Hälfte nach Osten und nach Westen.</li>
          <li>
            Nachgeführte Anlagen rechnen wir als Süd mit {formatNumber(meta.data.assumptions.trackedTilt)}° Neigung und dem Faktor{' '}
            {formatNumber(meta.data.assumptions.trackedFactor, 1)}.
          </li>
          <li>
            Neigungsklassen aus dem Register gehen mit ihrem Mittelwert ein (z. B. „21–40 Grad“ als 30°, „90 Grad“ für Fassaden).
          </li>
          <li>
            „Jetzt grün laden“ erscheint, wenn die aktuelle Schätzung mindestens {formatPercent(meta.data.assumptions.greenThreshold)}{' '}
            des heutigen Maximums erreicht.
          </li>
          <li>
            „Beste Zeit für Strom“ bewertet jede Stunde nach Erneuerbaren-Anteil im Netz{' '}
            {formatPercent(meta.data.assumptions.bestTimes.weightRenewable)}, Börsenpreis{' '}
            {formatPercent(meta.data.assumptions.bestTimes.weightPrice)}, Solarprognose{' '}
            {formatPercent(meta.data.assumptions.bestTimes.weightPv)} und empfiehlt pro Tag die besten{' '}
            {meta.data.assumptions.bestTimes.windowHours} zusammenhängenden Stunden. Ohne Netzprognose (für morgen meist noch
            nicht verfügbar) zählen nur Börsenpreis und Solarprognose, im selben Verhältnis. Das ist eine Schätzung, keine
            Tarifberatung; der Börsenpreis enthält keine Steuern, Umlagen und Netzentgelte.
          </li>
          <li>
            Die Stromampel stammt von Energy-Charts (Fraunhofer ISE) und wird für die Postleitzahl 86830 abgefragt: Grün
            heißt viel Ökostrom im Netz, Gelb durchschnittlich, Rot wenig. „Netzengpass“ bedeutet, dass das Stromnetz in der
            Region gerade an seine Grenzen kommt. Die Ampel gibt es nur für den laufenden Tag; in der Tabelle steht je
            Stunde der ungünstigste Wert ihrer vier Viertelstunden.
          </li>
          <li>
            Der Marktwert des Sonnenstroms ist die geschätzte Erzeugung jeder Viertelstunde mal dem Day-Ahead-Börsenpreis
            (Gebotszone Deutschland/Luxemburg). Negative Preise mindern den Wert. Hat weniger als{' '}
            {formatPercent(meta.data.assumptions.market.minPricedShare)} der Erzeugung eines Tages einen Preis, gilt der Tag
            als unvollständig. Das ist nicht die Vergütung der Anlagenbetreiber: Viele erhalten eine feste EEG-Vergütung,
            und ein Teil des Stroms wird selbst verbraucht.
          </li>
        </ul>
      ) : (
        <p role="status">{meta.status === 'loading' ? 'Annahmen werden geladen …' : 'Annahmen konnten nicht geladen werden.'}</p>
      )}

      <h2>Eigenversorgung</h2>
      <p>
        Die Eigenversorgungsquote vergleicht die geschätzte Erzeugung aller Solaranlagen mit dem geschätzten Stromverbrauch
        der Stadt, Viertelstunde für Viertelstunde. Sie ist bilanziell gemeint: Ob der Strom physikalisch in Schwabmünchen
        verbraucht wird, spielt keine Rolle, und mittags im Sommer sind Werte über 100 % möglich.
      </p>
      {meta.status === 'ok' ? (
        <ul data-testid="consumption-assumptions">
          <li>
            Jahresverbrauch {formatNumber(meta.data.assumptions.consumption.annualMwh)} MWh (Datenstand{' '}
            {meta.data.assumptions.consumption.dataYear}): Haushalte {formatNumber(meta.data.assumptions.consumption.householdsMwh)} MWh,
            Gewerbe und Industrie {formatNumber(meta.data.assumptions.consumption.commercialMwh)} MWh, Kommune{' '}
            {formatNumber(meta.data.assumptions.consumption.municipalMwh)} MWh, laut Energienutzungsplan Lech-Wertach.
          </li>
          <li>
            Verteilt über die Standardlastprofile 2025 des BDEW: Haushalte nach H25, Kommune nach G25. Von Gewerbe und Industrie
            folgen {formatPercent(1 - meta.data.assumptions.consumption.commercialBandShare)} dem Profil G25, der Rest{' '}
            ({formatPercent(meta.data.assumptions.consumption.commercialBandShare)}) gilt als gleichmäßige Grundlast rund um die Uhr.
          </li>
          <li>Sonntage und Feiertage in Bayern rechnen wir wie im Profil vorgesehen, Heiligabend und Silvester wie Samstage.</li>
          <li>
            Wir zählen nur Solarstrom. Laut Energienutzungsplan decken alle erneuerbaren Quellen zusammen, also auch Wasserkraft
            und Biogas, bilanziell {formatPercent(meta.data.assumptions.consumption.reportRenewableShare)} des Verbrauchs. Auch
            diese Quote und die Erzeugungswerte des Energienutzungsplans zählen nur regenerative Erzeugung; Strom aus
            Erdgas-Blockheizkraftwerken ist darin nicht enthalten.
          </li>
        </ul>
      ) : null}

      <h2 id="erneuerbar">Was zählt als erneuerbar?</h2>
      <p>
        Ob eine Anlage als erneuerbar zählt, entscheidet ihr Energieträger im Marktstammdatenregister, nicht der Anlagentyp. Ein
        Blockheizkraftwerk (Kraft-Wärme-Kopplung) erzeugt Strom und Wärme zugleich und ist damit effizient, aber nur dann
        erneuerbar, wenn es Biomasse, Biogas, Klärgas oder Deponiegas verbrennt. Mit Erdgas ist es fossil.
      </p>
      {meta.status === 'ok' ? (
        <ul data-testid="energy-carriers">
          <li>Erneuerbar: {meta.data.assumptions.energyCarriers.renewable.join(', ')}. Biogas, Klärgas und Deponiegas führt das Register unter Biomasse.</li>
          <li>Fossil: {meta.data.assumptions.energyCarriers.fossil.join(', ')}.</li>
          <li>
            Alles andere, auch ein fehlender Energieträger oder „andere Gase“, gilt als unbekannt und zählt nicht als erneuerbar.
          </li>
        </ul>
      ) : null}
      <p>
        Live-Werte, Eigenversorgungsquote, vermiedenes CO₂ und Rekorde zählen nur erneuerbare Erzeugung, derzeit Solarstrom. Fossile
        Kraft-Wärme-Kopplung geht dort nicht ein. Sie erscheint im Strommix der Stadt und auf der Anlagenkarte als eigene Kategorie
        „Kraft-Wärme-Kopplung (Erdgas)“ mit ihrer installierten Leistung. Für Kraft-Wärme-Kopplung mit erneuerbarem Energieträger
        gibt es keine belastbare Quelle für die laufende Erzeugung; auch sie zeigen wir deshalb nur mit der installierten Leistung,
        ohne Live-Wert. Die Verbrauchs- und Quotenwerte aus dem Energienutzungsplan zählen ebenfalls nur regenerative Erzeugung.
      </p>

      <h2 id="ausrichtung">Ausrichtung der Anlagen</h2>
      <p>
        Die Karte „Ausrichtung der Anlagen“ teilt die installierte Leistung nach der Hauptausrichtung aus dem
        Marktstammdatenregister auf. Die beiden Tageskurven darunter sind keine Messung und keine Wetterprognose: Sie stammen aus
        einem vereinfachten Modell für wolkenlosen Himmel am 21. Juni, ohne Verschattung, und vergleichen die tatsächliche Mischung
        der Modulflächen mit derselben Leistung rein nach Süden. Beide Kurven sind auf die Spitze der Südausrichtung bezogen; es
        zählt nur die Form. Als Breite geben wir an, wie lange eine Kurve mindestens die Hälfte ihrer eigenen Spitze erreicht.
      </p>

      <h2 id="eeg">Ende der EEG-Förderung</h2>
      <p>
        Die feste Einspeisevergütung nach dem Erneuerbare-Energien-Gesetz gilt für das Jahr der Inbetriebnahme und 20 weitere
        Kalenderjahre. Wir ordnen jede Solaranlage in Betrieb dem Jahr zu, in dem diese Frist endet; Anlagen von vor dem Jahr 2000
        zählen ab 2000. Grundlage ist allein das Inbetriebnahmedatum. Ob eine Anlage tatsächlich eine Vergütung erhält, etwa weil
        sie den Strom direkt vermarktet, wissen wir nicht. Balkonkraftwerke lassen wir weg, weil sie meist ohne Vergütung
        einspeisen. Gezeigt werden nur Summen je Jahr.
      </p>

      <h2 id="speicher">Batteriespeicher im Detail</h2>
      <p>
        Wir zählen je Jahr die Batteriespeicher und die Solaranlagen, die in diesem Jahr in Betrieb gingen, und setzen beide ins
        Verhältnis: neue Speicher je 100 neue Solaranlagen. Balkonkraftwerke zählen bei den Solaranlagen nicht mit. Das ist nicht
        der Anteil der Anlagen mit Speicher. Dafür müsste jeder Speicher seiner Solaranlage zugeordnet sein; das
        Marktstammdatenregister kennt diese Zuordnung nur für einen Teil der Speicher. Ein nachgerüsteter Speicher zählt im Jahr
        seiner eigenen Inbetriebnahme, der Wert kann deshalb über 100 liegen. Die typische Größe ist der Median der nutzbaren
        Kapazität: Die Hälfte der Speicher ist kleiner, die Hälfte größer. Ein Mittelwert wäre von einzelnen Großspeichern
        verzerrt. Wir nennen den Median erst ab drei Speichern. Gezeigt werden nur Summen und Mediane.
      </p>

      <h2>Anlagen der Stadt</h2>
      <p>
        Der Abschnitt „Was macht die Stadt selbst?“ zeigt Solaranlagen und Blockheizkraftwerke, deren Betreiber im Marktstammdatenregister die Stadt
        Schwabmünchen oder einer ihrer Eigenbetriebe ist. Welche Betreiber dazugehören, legen wir anhand ihrer Registernummer
        fest. Es sind immer Organisationen, nie natürliche Personen; nur bei diesen Anlagen zeigen wir den Namen aus dem Register.
      </p>
      <p>
        Der Jahresertrag ist geschätzt: installierte Leistung × durchschnittlicher Ertrag je kWp aller Anlagen in Schwabmünchen im
        Referenzjahr (bzw. ein pauschaler Wert, solange das Referenzjahr fehlt). Ausrichtung und Verschattung der einzelnen Anlage
        bleiben unberücksichtigt. Blockheizkraftwerke der Stadt stehen mit Energieträger und installierter Leistung in einer
        eigenen Liste, ohne Ertragsschätzung: Ein Blockheizkraftwerk mit Klärgas zählt als erneuerbar, eines mit Erdgas nicht.
      </p>

      <h2>Gedankenspiel</h2>
      <p>
        Auf der Seite <a href="/szenario">Gedankenspiel ausprobieren</a> lässt sich ausprobieren, wie viel ihres Strombedarfs die
        Stadt mit mehr Solaranlagen und Speichern decken könnte. Grundlage ist ein ganzes Wetterjahr: die stündliche Einstrahlung aus
        dem Open-Meteo-Archiv und der geschätzte Verbrauch derselben Stunden. Zusätzliche Anlagen sind so ausgerichtet wie die
        heutigen. Alle Speicher zählen als ein gemeinsamer Speicher, der nur mit Überschuss lädt; die zeitgleiche Deckung ist deshalb
        eine Obergrenze. Das ist ein Gedankenspiel, keine Prognose.
      </p>
      <p>
        Der dritte Regler stellt gedachte Windräder dazu. In Schwabmünchen steht kein Windrad, und das Gedankenspiel sagt nichts
        darüber, ob und wo eines gebaut werden dürfte. Der Ertrag folgt der stündlichen Windgeschwindigkeit in 100 m Höhe aus dem
        Open-Meteo-Archiv, umgerechnet auf die Nabenhöhe, und einer allgemeinen Kennlinie für Schwachwindanlagen (keine
        Herstellerangabe): unterhalb der Einschaltgeschwindigkeit nichts, dann ein Anstieg mit der dritten Potenz bis zur
        Nennleistung, bei Sturm Abschaltung. Ein pauschaler Abschlag steht für Stillstand, Leitungsverluste und Abschaltungen wegen
        Schall, Schatten oder Fledermäusen. Mehrere Windräder nehmen sich im Modell nicht gegenseitig den Wind. Das Wettermodell
        kennt keine einzelnen Standorte; der Jahresertrag ist deshalb nur grob richtig und keine Planungsgrundlage.
      </p>
      {meta.status === 'ok' ? (
        <ul data-testid="scenario-assumptions">
          <li>
            Wirkungsgrad eines vollen Lade- und Entladezyklus: {formatPercent(meta.data.assumptions.scenario.roundTripEfficiency)}
          </li>
          <li>
            Ertrag der städtischen Anlagen, solange das Wetterjahr fehlt:{' '}
            {formatNumber(meta.data.assumptions.scenario.fallbackSpecificYield)} kWh je kWp und Jahr
          </li>
          <li>
            Gedachtes Windrad: {formatNumber(meta.data.assumptions.scenario.wind.turbineKw / 1000, 1)} MW Nennleistung,{' '}
            {formatNumber(meta.data.assumptions.scenario.wind.hubHeightM)} m Nabenhöhe; Höhenexponent{' '}
            {formatNumber(meta.data.assumptions.scenario.wind.shearExponent, 1)}
          </li>
          <li>
            Leistung ab {formatNumber(meta.data.assumptions.scenario.wind.cutInMs)} m/s, Nennleistung ab{' '}
            {formatNumber(meta.data.assumptions.scenario.wind.ratedMs)} m/s, Abschaltung ab{' '}
            {formatNumber(meta.data.assumptions.scenario.wind.cutOutMs)} m/s
          </li>
          <li>Pauschaler Abschlag: {formatPercent(1 - meta.data.assumptions.scenario.wind.lossFactor)}</li>
          {meta.data.assumptions.scenario.wind.fullLoadHours !== null ? (
            <li>
              Für das Wetterjahr {meta.data.assumptions.scenario.wind.referenceYear} ergibt das Modell rund{' '}
              {formatNumber(meta.data.assumptions.scenario.wind.fullLoadHours)} Volllaststunden je Windrad.
              {meta.data.assumptions.scenario.wind.note ? ` ${meta.data.assumptions.scenario.wind.note}` : ''}
            </li>
          ) : null}
        </ul>
      ) : null}

      <h2>E-Auto-Anteil</h2>
      <p>
        Den Anteil der Pkw mit Elektroantrieb veröffentlicht das Kraftfahrt-Bundesamt vierteljährlich je Gemeinde; wir laden ihn
        einmal im Monat. Drei Einschränkungen: Auf Gemeindeebene gibt es nur den Anteil, keine absoluten Zahlen, deshalb rechnen wir
        nicht „E-Autos pro Ladepunkt“. „Elektro“ umfasst reine E-Autos, Plug-in-Hybride und Brennstoffzelle; einen reinen Anteil
        batterieelektrischer Autos gibt es nicht. Gezählt wird am Zulassungsort, Firmenflotten können kleine Gemeinden verzerren.
        Werte, die das KBA nicht veröffentlicht, zeigen wir nicht.
      </p>

      <h2>Umrechnungen</h2>
      <p>
        Unter der Live-Zahl rechnen wir den heutigen Ertrag in Alltagsgrößen um. Das ist eine Spielerei mit runden Werten, keine
        Messung.
      </p>
      {meta.status === 'ok' ? (
        <ul data-testid="equivalents">
          {meta.data.equivalents.map((item) => (
            <li key={item.key}>
              {EQUIVALENT_LABELS[item.key] ?? item.key}: {formatNumber(item.kwh, item.kwh < 1 ? 3 : 1)} kWh – {item.source}
            </li>
          ))}
        </ul>
      ) : null}

      <h2 id="co2">Vermiedenes CO₂</h2>
      {meta.status === 'ok' && meta.data.co2 ? (
        <p>
          Wir multiplizieren die geschätzte Solarstrommenge mit dem durchschnittlichen CO₂-Emissionsfaktor des deutschen
          Strommixes: {formatNumber(meta.data.co2.gramsPerKwh)} g CO₂ je kWh ({meta.data.co2.year}, {meta.data.co2.source}).
        </p>
      ) : (
        <p>Sobald ein Emissionsfaktor hinterlegt ist, zeigen wir hier, wie viel CO₂ der Sonnenstrom rechnerisch vermeidet.</p>
      )}
      <p>
        Das ist eine grobe Schätzung: Der Durchschnittsfaktor ist nicht der Kraftwerksmix, den Solarstrom tatsächlich verdrängt.
        Eigenverbrauch und Einspeisung behandeln wir gleich, die Herstellung der Anlagen ist nicht berücksichtigt.
      </p>

      <h2 id="rekorde">Rekorde</h2>
      <p>
        Die Rekorde stammen aus Tageswerten, die aus den geschätzten Viertelstundenwerten berechnet werden. Wird ein Tag mit
        Satellitendaten nachkorrigiert, rechnen wir ihn neu und bewerten die Rekorde neu. Bei Gleichstand zählt der frühere Tag.
        Der heutige Tag zählt vorläufig mit.
      </p>
      <p>
        Eine „grüne Phase“ ist die längste zusammenhängende Zeit eines Tages, in der die geschätzte Solarleistung mindestens so
        hoch ist wie der geschätzte Strombedarf der Stadt (siehe Eigenversorgung).
      </p>
      <h2 id="rueckblick">Jahresrückblick</h2>
      <p>
        Der Jahresrückblick rechnet nicht mit den Live-Schätzungen, sondern mit stündlichen Einstrahlungsdaten aus dem Wetterarchiv von
        Open-Meteo. Für jede Stunde nehmen wir den Ertrag pro kWp, berechnet mit der Ausrichtung der Anlagen zu dem Zeitpunkt, an dem die
        Datei erstellt wurde, und multiplizieren ihn mit der Leistung, die an diesem Tag laut Marktstammdatenregister in Betrieb war. Eine Satellitenkorrektur gibt es dabei nicht. Deshalb weichen die
        Summen etwas von den Tageswerten und Rekorden ab.
      </p>
      <h2 id="monatsbericht">Monatsbericht</h2>
      <p>
        Der Monatsbericht summiert die Tageswerte, die das Dashboard selbst geschätzt hat, einschließlich der Nachkorrektur mit
        Satellitendaten. Er beginnt deshalb mit dem ersten gespeicherten Tag; der laufende Monat zählt bis gestern und ist als
        unvollständig gekennzeichnet. Der Vergleich mit dem Vorjahresmonat stammt aus dem Referenzjahr des Jahresrückblicks, also
        aus Wetterarchivdaten ohne Satellitenkorrektur. Beide Rechenwege weichen voneinander ab, der Vergleich ist nur ein grober
        Anhalt. Beim Zubau zählt das Datum der Inbetriebnahme; Leistung und Speicherkapazität nennen wir erst ab drei Anlagen im
        Monat. Marktwert und negative Preise sind die Summen der Tage, für die Börsenpreise vorliegen.
      </p>

      <h2 id="waermepumpen">Wärmepumpen-Wetter</h2>
      <p>
        Der COP sagt, wie viele Kilowattstunden Wärme eine Wärmepumpe aus einer Kilowattstunde Strom macht. Wir schätzen ihn für jede
        Stunde mit der Carnot-Formel: COP = Gütegrad × T_Vorlauf / (T_Vorlauf − T_Außen), Temperaturen in Kelvin
        {heatPump.status === 'ok' ? (
          <>
            , mit einem Gütegrad von {formatNumber(heatPump.data.assumptions.carnotEfficiency, 2)}, gedeckelt bei{' '}
            {formatNumber(heatPump.data.assumptions.maxCop)}. Für Fußbodenheizung nehmen wir {formatNumber(heatPump.data.assumptions.flowTempFloor)} °C
            Vorlauf an, für Heizkörper {formatNumber(heatPump.data.assumptions.flowTempRadiator)} °C
          </>
        ) : null}
        . Den Tageswert gewichten wir nach Heizbedarf: Kalte Stunden zählen mehr als milde.
      </p>
      <p>
        Das ist ein Richtwert für Luft-Wasser-Wärmepumpen. Echte Geräte liegen je nach Modell, Abtauung und Einstellung darüber oder
        darunter. Die Temperatur stammt von Open-Meteo.
      </p>
      <p>
        Gradtage zeigen, wie viel geheizt werden muss. Wir nutzen die Gradtagzahl G20/15 nach VDI 4710
        {heatPump.status === 'ok' ? (
          <>
            : An Tagen mit einem Tagesmittel unter {formatNumber(heatPump.data.assumptions.heatingLimit)} °C zählt die Differenz zu{' '}
            {formatNumber(heatPump.data.assumptions.indoorTemp)} °C Raumtemperatur
          </>
        ) : null}
        . Verglichen wird der Monat bis gestern mit denselben Tagen im Vorjahr, soweit sie in beiden Jahren vollständig vorliegen.
      </p>

      <h2>Balkonkraftwerke</h2>
      <p>
        Balkonkraftwerke (Steckersolargeräte) müssen im Marktstammdatenregister angemeldet werden. Viele sind es nicht, deshalb liegt
        die tatsächliche Zahl höher als die gezählte.
        {balcony.status === 'ok'
          ? ` Die Leistung eines Jahres zeigen wir erst ab ${formatNumber(balcony.data.minGroup)} Geräten, damit sich keine einzelnen Geräte herauslesen lassen.`
          : ''}
      </p>
      <h2 id="wasserkraft">Wasserkraft</h2>
      <p>
        Für die Wasserkraft zeigen wir keinen aktuellen Wert, sondern die installierte Leistung und den erwarteten Jahresertrag.
        Messwerte der Anlagen sind nicht öffentlich. Aus dem Abfluss von Wertach und Singold ließe sich die Leistung schätzen, aber
        die Pegeldaten des Freistaats dürfen wir nicht automatisch abrufen: Die Seiten des Hochwassernachrichtendienstes sind nur zum
        privaten Gebrauch freigegeben, und der Gewässerkundliche Dienst gibt seine Daten nur über ein Formular von Hand heraus.
      </p>
      <p data-testid="hydro-assumptions">
        Jahresertrag = installierte Leistung × Volllaststunden
        {meta.status === 'ok'
          ? `. Wir rechnen mit ${formatNumber(meta.data.assumptions.hydro.fullLoadHours)} Volllaststunden im Jahr. Quelle: ${meta.data.assumptions.hydro.source}`
          : ''}
        {hydro.status === 'ok'
          ? `. Für ${formatNumber(hydro.data.units)} ${hydro.data.units === 1 ? 'Anlage' : 'Anlagen'} mit zusammen ${formatNumber(hydro.data.capacityKw)} kW ergibt das rund ${formatNumber(hydro.data.annualMwh)} MWh im Jahr`
          : ''}
        . Den Anteil am Stromverbrauch rechnen wir gegen den Jahresverbrauch der Stadt aus dem Energienutzungsplan.
      </p>
      <p>
        Das Marktstammdatenregister führt für Schwabmünchen weniger Anlagen und weniger Leistung als der Energienutzungsplan
        (8 Anlagen, 5.170 kW, 21.361 MWh im Jahr). Wir rechnen mit den Anlagen aus dem Register und übernehmen aus dem
        Energienutzungsplan nur das Verhältnis von Erzeugung zu Leistung.
      </p>
      <p>
        Grenzen: Der Wert ist ein Mittel über viele Jahre. Nasse und trockene Jahre, Jahreszeiten, Revisionen und
        Hochwasserabschaltungen bildet er nicht ab. Wir zeigen nur die Summe aller Anlagen. Die Wasserkraft zählt nicht in die
        Live-Werte und nicht in die Eigenversorgungsquote.
      </p>
      <p data-testid="hydro-usage">
        Mit dem Jahresertrag rechnen wir an drei Stellen weiter. Im <a href="/rueckblick">Jahresrückblick</a> steht er als eigene Zahl
        neben dem Sonnenstrom, für die Anlagen, die am 31. Dezember des Jahres in Betrieb waren; Monatswerte gibt es dafür nicht. Im{' '}
        <a href="/szenario">Gedankenspiel</a> geht er als gleichmäßiges Band ein: Jahresertrag geteilt durch 8.760 Stunden, in jeder
        Stunde gleich viel. Das überschätzt trockene und unterschätzt nasse Zeiten. Und das vermiedene CO₂ rechnen wir wie beim
        Sonnenstrom mit dem Emissionsfaktor des deutschen Strommix (siehe <a href="#co2">Vermiedenes CO₂</a>).
      </p>
      <h2 id="strommix">Strommix der Stadt</h2>
      <p>
        Die Karte „Strommix der Stadt“ auf der Startseite zeigt alle Erzeugungsanlagen in Betrieb, die das Marktstammdatenregister
        für Schwabmünchen führt: Sonne, Wasserkraft, Wind und Kraft-Wärme-Kopplung. Letztere teilen wir nach dem Energieträger:
        „Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas)“ ist erneuerbar, „Kraft-Wärme-Kopplung (Erdgas)“ ist fossil und erzeugt
        vor allem Strom und Wärme für den Eigenbedarf von Betrieben und Einrichtungen (siehe{' '}
        <a href="#erneuerbar">Was zählt als erneuerbar?</a>). Anlagen mit unbekanntem Energieträger stehen in der fossilen Gruppe. Die
        Balken zeigen die installierte Leistung, nicht die Erzeugung: Ein Blockheizkraftwerk läuft, wenn Wärme gebraucht wird, eine
        Solaranlage, wenn die Sonne scheint. Wie viel die anderen Anlagen gerade liefern, wissen wir nicht. Für die Sonne
        steht daneben unsere Schätzung der aktuellen Leistung; für die Wasserkraft gibt es keine (siehe{' '}
        <a href="#wasserkraft">Wasserkraft</a>).
      </p>
      <p>
        Gibt es von einer Art weniger als drei Anlagen, nennen wir nur die Anzahl und keine Leistung, damit sich nichts auf eine
        einzelne Anlage zurückrechnen lässt. Dasselbe gilt, wenn die Summe abzüglich der Punkte auf der Anlagenkarte nur eine oder zwei
        Anlagen übrig ließe. Stehen alle Anlagen einer Art ohnehin einzeln mit ihrer Leistung auf der Anlagenkarte, nennen wir die
        Leistung auch bei weniger als drei Anlagen. Energieträger werden nur gezählt, nicht nach Leistung aufgeschlüsselt.
      </p>
      <h2 id="anlagenkarte">Anlagenkarte</h2>
      <p>
        Auf der <a href="/karte">Anlagenkarte</a> erscheinen einzeln nur Anlagen in Betrieb, für die das Marktstammdatenregister
        Koordinaten veröffentlicht (über 30 kW) und die einem Unternehmen, der Stadt oder einer anderen Organisation ohne Personenbezug
        gehören. Das gilt auch für Kraft-Wärme-Kopplung (erneuerbar wie fossil) und Windkraft; im Popup steht der Energieträger. PV-Freiflächen, Wasserkraftanlagen
        und Batteriespeicher mit Koordinaten zeigen wir unabhängig vom Betreiber, den Namen aber nur bei Organisationen. Betreiber, deren Firmenname Namen von Personen enthält, nehmen wir ganz aus. Alle übrigen Anlagen
        zählen nur in der Zusammenfassung für das ganze Stadtgebiet; Ortsteile kennt das Register nicht.
      </p>
      <h2 id="vergleich">Vergleich pro Kopf</h2>
      <p data-testid="comparison-method">
        Die Karte „Sonnenstrom pro Kopf“ auf der Startseite stellt Schwabmünchen neben Bobingen, Königsbrunn, die Gemeinden des Lechfelds und die direkten Nachbargemeinden; der Landkreis Augsburg steht als Bezugswert darunter. Der Wert
        ist die installierte Solarleistung in Betrieb geteilt durch die Einwohnerzahl
        {comparison.status === 'ok'
          ? ` (Stand ${formatDate(comparison.data.populationDate)}, ${comparison.data.populationSource})`
          : ''}
        . Die Leistung zählen wir aus dem wöchentlichen Abzug des Marktstammdatenregisters. Von den anderen Gemeinden speichern wir
        nur Summen, keine einzelnen Anlagen. Für diesen Vergleich ordnen wir alle Anlagen nur über den Gemeindeschlüssel zu, auch
        die in Schwabmünchen; der Wert der Stadt kann deshalb leicht von der Summe auf der Startseite abweichen, die
        Anlagen ohne Gemeindeschlüssel zusätzlich über die Postleitzahl zuordnet. Der Landkreis enthält alle genannten Gemeinden. Kleine Gemeinden schwanken stärker: Eine einzelne große Anlage verschiebt dort den Wert deutlich. Viel Fläche und große Freiflächenanlagen heben den Wert
        je Einwohner; der Vergleich sagt nichts darüber, wie viele Dächer belegt sind.
      </p>
      <h2 id="ladesaeulen">Ladesäulen live</h2>
      <p>
        Ob ein Ladepunkt frei, belegt oder außer Betrieb ist, kommt aus der offenen Ladesäulen-Datenbank von MobiData BW. Der Server
        fragt sie alle 10 Minuten für den Umkreis von 5 km ab. Live-Daten gibt es nur, wo der Betreiber sie liefert: derzeit über
        Eco-Movement (u. a. reev, TotalEnergies, eCarUp, BayWa), EWE und chargecloud (Präg). Für andere Betreiber, etwa LEW Natur oder Georg Jos. Kaes,
        steht „kein Live-Status“.
      </p>
      <p>
        Grüner Rand: mindestens ein Ladepunkt frei. Gelber Rand: alle belegt. Grauer Rand: außer Betrieb oder unbekannt. „Frei seit“
        nennt die letzte Statusänderung, die der Betreiber gemeldet hat. Ist der letzte Abruf älter als 30 Minuten, zeigt die Seite den
        Status nicht mehr an.
      </p>
      <p>
        Ladepunkte, die im Ladesäulenregister fehlen, erscheinen als eigene Standorte ohne Hausnummer und mit auf rund 100 m
        gerundeter Lage, weil dahinter auch eine private Wallbox stehen kann. Die Kennzahlen zählen weiter nur das
        Ladesäulenregister. Den Verlauf einzelner Ladepunkte veröffentlicht die Seite nicht.
      </p>
      <p>
        Aus den Statuswechseln rechnen wir die Auslastung: belegt ÷ (frei + belegt), und die Verfügbarkeit: (frei + belegt) ÷ (frei +
        belegt + außer Betrieb). Zeit ohne bekannten Status zählt nicht mit. Beide Werte sind Mittel über höchstens 90 Tage und
        erscheinen erst, wenn mindestens 14 Tage Daten vorliegen; einzelne Tage zeigen wir nie, weil sich daraus einzelne Ladevorgänge
        ablesen ließen. Zwischen zwei Abrufen liegen 10 Minuten, kürzere Belegungen können fehlen. Standorte, die nur aus den Live-Daten
        stammen, bekommen keine Auswertung.
      </p>
      <p>
        Der Ad-hoc-Preis je Kilowattstunde stammt ebenfalls von MobiData BW und wird einmal in der Woche abgerufen. Manche Betreiber
        melden ihn netto mit Steuersatz; dann rechnen wir die Mehrwertsteuer dazu und nennen beide Werte. Fehlt die Steuerangabe,
        steht der Preis so da, wie er geliefert wird, mit diesem Hinweis. Zeitabhängige Gebühren, etwa fürs Blockieren, nennt die
        Quelle nicht verlässlich; wir weisen nur darauf hin, dass es sie gibt. Tarife, deren Stand älter als zwölf Monate ist,
        zeigen wir nicht. Verbindlich ist immer der Preis an der Ladesäule.
      </p>
      <h2 id="stromnetz">Stromnetz</h2>
      <p>
        Die Seite <a href="/netz">Stromnetz</a> zeigt keine eigenen Schätzungen, sondern Daten für ganz Deutschland von Energy-Charts
        (Fraunhofer ISE). Unser Server ruft sie ab; Ihr Browser spricht dabei nur mit singoldstrom.de.
      </p>
      <ul>
        <li>
          <strong>Netzfrequenz:</strong> Messwerte aus Freiburg, ein Wert je Sekunde. Sie liegen zwei bis drei Minuten hinter der
          Echtzeit; der Server fragt höchstens alle 30 Sekunden nach, und nur solange jemand die Seite offen hat.
        </li>
        <li>
          <strong>Strommix Deutschland:</strong> öffentliche Nettostromerzeugung in Viertelstunden, mit ein bis zwei Stunden Verzug.
          Gezeigt wird die jüngste Viertelstunde, für die alle Energieträger einen Wert haben. Braun- und Steinkohle stehen
          zusammen als Kohle, Wind an Land und auf See als Wind; Öl, Müll, Geothermie, Pumpspeicher und Sonstiges als Sonstige.
          Der Stromhandel mit dem Ausland zählt nicht zur Erzeugung.
        </li>
        <li>
          <strong>Börsenstrompreise:</strong> Day-Ahead-Preise für Deutschland und Luxemburg je Viertelstunde, die letzten 30
          Tage. Das ist der Großhandelspreis ohne Steuern, Umlagen und Netzentgelte, nicht der Preis auf der Stromrechnung.
        </li>
      </ul>
      <p data-testid="forecast-method">
        <strong>Deutschland in der Tageskurve:</strong> Hinter der Tageskurve der Stadt liegen zwei dünne Linien mit der Prognose
        von Energy-Charts für Deutschland: die Solarerzeugung und die Last (der Stromverbrauch). Deutschland erzeugt Gigawatt, die
        Stadt Kilowatt; deshalb zeigen wir jede der beiden Linien im Verhältnis zu ihrer eigenen Tagesspitze, auf einer eigenen
        Skala von 0 bis 100 %. Ablesen lässt sich daran der Verlauf: wann die Sonne im ganzen Land am meisten liefert und wann
        der Verbrauch am höchsten ist. Die Höhe der Linien lässt sich mit der Kurve der Stadt nicht vergleichen. Die Prognose
        holt unser Server höchstens einmal je Stunde; die Linien lassen sich über die Legende ausblenden.
      </p>
      <p data-testid="solar-share-method">
        <strong>Solaranteil im Vergleich:</strong> Auf der Startseite steht, welchen Teil des Verbrauchs die Sonne gerade deckt, für
        Schwabmünchen und für Deutschland. Beide Werte sind Erzeugung geteilt durch Verbrauch: für die Stadt unsere Schätzung der
        PV-Leistung geteilt durch den geschätzten Verbrauch, für Deutschland die Nettostromerzeugung aus Sonne geteilt durch die Last
        laut Energy-Charts. Weil der Strommix mit Verzug kommt, nehmen wir für die Stadt den Wert derselben Viertelstunde; deshalb
        steht eine eigene Uhrzeit dabei. Werte über 100 % heißen: mehr Sonnenstrom als Verbrauch.
      </p>
      <h2>Grenzen</h2>
      <p>
        Schnee, Verschattung, Abregelung und Ausfälle einzelner Anlagen kennt die Schätzung nicht. Die Einstrahlung gilt für die
        Stadtmitte. Kleine Anlagen zeigen wir nie einzeln, sondern nur zusammengefasst.
      </p>
      <p>
        „Neu seit dem letzten Import“ vergleicht zwei wöchentliche Abzüge des Marktstammdatenregisters. Neu ist eine Anlage, sobald
        sie dort als in Betrieb geführt wird, auch wenn sie schon länger läuft: Viele Anlagen werden erst Wochen oder Monate nach
        der Inbetriebnahme eingetragen. Gruppen mit weniger als drei Anlagen nennen wir ohne Leistung, damit keine einzelne Anlage
        erkennbar ist.
      </p>

      <h2>Quellen und Datenstand</h2>
      {meta.status === 'ok' ? (
        <ul>
          {meta.data.sources.map((source) => {
            // Forecast and satellite irradiance are fetched by the same cron run
            const importKey: 'mastr' | 'charging' | 'irradiance' | 'evShare' | null =
              source.key === 'open-meteo' || source.key === 'satellite'
                ? 'irradiance'
                : source.key === 'mastr' || source.key === 'charging'
                  ? source.key
                  : source.key === 'kba'
                    ? 'evShare'
                    : null;
            const run = importKey === null ? null : meta.data.imports[importKey];
            return (
              <li key={source.key}>
                <a href={source.url}>{source.name}</a>, {source.publisher}, {source.license}
                {run?.lastSuccessAt ? ` – Stand ${formatDateTime(run.lastSuccessAt)}` : ''}
              </li>
            );
          })}
        </ul>
      ) : null}
      <p>
        Die zusammengefassten Daten gibt es als CSV unter <a href="/daten">Daten</a>; eigene Schätzungen stehen unter CC BY 4.0.
        Wie aktuell die Quellen sind, zeigt der <a href="/status">Status</a>.
      </p>
    </ProsePage>
  );
}
