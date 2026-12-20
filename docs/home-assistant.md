# Singoldstrom in Home Assistant

Singoldstrom hat eine offene API. Der Endpunkt `https://singoldstrom.de/api/now` liefert die wichtigsten aktuellen
Werte in einer flachen Antwort: geschätzte PV-Leistung, Erzeugung heute, Eigenversorgung und Börsenpreis. Die
vollständige Beschreibung aller Endpunkte steht unter `https://singoldstrom.de/api/openapi.json` und auf der Seite
`https://singoldstrom.de/entwickler`.

## Vorlage

In die `configuration.yaml` einfügen und Home Assistant neu starten. Es entstehen vier Sensoren.

```yaml
rest:
  - resource: https://singoldstrom.de/api/now
    scan_interval: 900
    sensor:
      - name: "Singoldstrom PV-Leistung"
        unique_id: singoldstrom_pv_kw
        value_template: "{{ value_json.pvKw }}"
        unit_of_measurement: "kW"
        device_class: power
        state_class: measurement
      - name: "Singoldstrom Erzeugung heute"
        unique_id: singoldstrom_today_kwh
        value_template: "{{ value_json.todayKwh }}"
        unit_of_measurement: "kWh"
        device_class: energy
        state_class: total_increasing
      - name: "Singoldstrom Eigenversorgung"
        unique_id: singoldstrom_self_sufficiency
        value_template: "{{ (value_json.selfSufficiencyNow * 100) | round(0) if value_json.selfSufficiencyNow is not none else none }}"
        unit_of_measurement: "%"
        state_class: measurement
      - name: "Singoldstrom Börsenpreis"
        unique_id: singoldstrom_price
        value_template: "{{ value_json.priceCtKwh }}"
        unit_of_measurement: "ct/kWh"
        state_class: measurement
```

## Hinweise

- Die Werte sind Schätzungen, keine Messwerte.
- `scan_interval: 900` fragt alle 15 Minuten ab. Bitte nicht öfter als alle 5 Minuten abrufen; öfter ändern sich die
  Werte nicht.
- Fehlt ein Wert (zum Beispiel nachts der Preis für die nächste Viertelstunde), ist er `null`. Der Sensor zeigt dann
  „unbekannt“.
- `trafficLight` (Stromampel: `green`, `yellow`, `red`, `congestion`) lässt sich mit einem weiteren Sensor ohne Einheit
  auslesen: `value_template: "{{ value_json.trafficLight }}"`.
- Quellenangabe wie im Feld `attribution` der Antwort.
