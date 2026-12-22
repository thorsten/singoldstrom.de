/** Vorlage für Home Assistant (configuration.yaml); dieselbe steht in docs/home-assistant.md */
export const HOME_ASSISTANT_YAML = `rest:
  - resource: https://singoldstrom.de/api/now
    scan_interval: 900
    sensor:
      - name: "SingoldStrom PV-Leistung"
        unique_id: singoldstrom_pv_kw
        value_template: "{{ value_json.pvKw }}"
        unit_of_measurement: "kW"
        device_class: power
        state_class: measurement
      - name: "SingoldStrom Erzeugung heute"
        unique_id: singoldstrom_today_kwh
        value_template: "{{ value_json.todayKwh }}"
        unit_of_measurement: "kWh"
        device_class: energy
        state_class: total_increasing
      - name: "SingoldStrom Eigenversorgung"
        unique_id: singoldstrom_self_sufficiency
        value_template: "{{ (value_json.selfSufficiencyNow * 100) | round(0) if value_json.selfSufficiencyNow is not none else none }}"
        unit_of_measurement: "%"
        state_class: measurement
      - name: "SingoldStrom Börsenpreis"
        unique_id: singoldstrom_price
        value_template: "{{ value_json.priceCtKwh }}"
        unit_of_measurement: "ct/kWh"
        state_class: measurement
`;
