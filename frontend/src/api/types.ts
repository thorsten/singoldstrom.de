// Handgepflegte Typen der JSON-API (siehe src/Api/*Provider.php)

export interface LiveData {
  currentKw: number;
  timestamp: string | null;
  todayKwhSoFar: number;
  todayKwhForecast: number;
  yesterdayKwh: number;
  peakKwToday: number;
  greenCharging: boolean;
}

export interface Consumption {
  nowKw: number | null;
  shareNow: number | null;
  shareToday: number | null;
}

/**
 * GET /api/solar-share: Anteil des Verbrauchs, den die Sonne deckt, für Stadt und Deutschland in derselben Viertelstunde.
 * Anteile 0–1, über 1 möglich. Ohne aktuelle Daten sind timestamp, city und germany null.
 */
export interface SolarShare {
  timestamp: string | null;
  city: { share: number } | null;
  germany: { share: number } | null;
  source: string;
}

export interface ConsumptionAssumptions {
  householdsMwh: number;
  commercialMwh: number;
  municipalMwh: number;
  annualMwh: number;
  commercialBandShare: number;
  dataYear: number;
  reportRenewableShare: number;
}

export interface Summary {
  pv: { installedKwp: number; unitCount: number; addedKwpThisYear: number; addedUnitsThisYear: number };
  storage: { capacityKwh: number; unitCount: number; addedKwhThisYear: number; addedUnitsThisYear: number };
  charging: {
    stationCount: number;
    chargePointCount: number;
    fastChargePointCount: number;
    totalPowerKw: number;
    addedChargePointsThisYear: number;
  };
  live: LiveData;
  consumption: Consumption;
  dataStatus: { stale: boolean; problems: string[] };
  year: number;
}

export interface GenerationPoint {
  time: string;
  kw: number;
  forecast: boolean;
}

export interface Generation {
  date: string;
  now: string;
  points: GenerationPoint[];
  previous: { time: string; kw: number }[];
  totals: { kwh: number; kwhSoFar: number; previousKwh: number; peakKw: number; peakTime: string | null };
}

/**
 * GET /api/grid/forecast: Prognose für Solarerzeugung und Last in Deutschland (MW) für heute. Die Reihen können auf
 * verschiedenen Zeitrastern liegen; ohne aktuellen Abruf ist points leer.
 */
export interface GridForecast {
  date: string;
  fetchedAt: string | null;
  points: { time: string; solarMw: number | null; loadMw: number | null }[];
  source: string;
}

export interface BuildoutYear {
  year: number;
  /** null, wenn der Wert eine einzelne Anlage verraten würde (weniger als drei neue Anlagen) */
  addedKwp: number | null;
  /** null, bis seit dem letzten genannten Wert mindestens drei Anlagen dazu- oder weggekommen sind */
  cumulativeKwp: number | null;
  addedUnits: number;
  cumulativeUnits: number;
  /** null, wenn der Wert einen einzelnen Speicher verraten würde (weniger als drei Speicher) */
  addedStorageKwh: number | null;
  /** null, bis seit dem letzten genannten Wert mindestens drei Speicher dazu- oder weggekommen sind */
  cumulativeStorageKwh: number | null;
  addedChargingKw: number;
  cumulativeChargingKw: number;
  addedChargePoints: number;
  cumulativeChargePoints: number;
}

export interface LatestChanges {
  /** Datum des letzten erfolgreichen MaStR-Imports (YYYY-MM-DD) */
  importedAt: string;
  /** Datum des Imports davor, mit dem verglichen wurde (YYYY-MM-DD) */
  comparedTo: string;
  /** Gruppen mit weniger Anlagen haben keine Leistung (null) */
  minGroup: number;
  pv: { added: number; addedKwp: number | null; removed: number; removedKwp: number | null };
  /** Nur die Anzahl: aus PV minus Balkon ließe sich sonst die Leistung weniger Einzelanlagen errechnen */
  balcony: { added: number };
  storage: { added: number; addedKwh: number | null; removed: number; removedKwh: number | null };
}

export interface Buildout {
  years: BuildoutYear[];
  latestChanges: LatestChanges | null;
}

export interface SegmentRow {
  key: string;
  kwp: number;
  units: number;
  share: number;
}

export interface Segments {
  totalKwp: number;
  usage: SegmentRow[];
  location: SegmentRow[];
}

export interface ImportStatus {
  lastSuccessAt: string | null;
  lastRunAt: string | null;
  lastStatus: 'running' | 'success' | 'failed' | null;
}

export interface Equivalent {
  key: string;
  kwh: number;
  source: string;
}

export interface Co2Meta {
  gramsPerKwh: number;
  year: number;
  source: string;
  url: string | null;
}

export interface Meta {
  /** null, solange kein CO₂-Faktor konfiguriert ist */
  co2: Co2Meta | null;
  sources: { key: string; name: string; publisher: string; url: string; license: string }[];
  equivalents: Equivalent[];
  imports: { mastr: ImportStatus; charging: ImportStatus; irradiance: ImportStatus; evShare: ImportStatus };
  assumptions: {
    performanceRatio: number;
    fallbackAzimuth: number;
    fallbackTilt: number;
    trackedTilt: number;
    trackedFactor: number;
    greenThreshold: number;
    fallbackShare: number;
    /** Energieträger, die als erneuerbar bzw. fossil zählen; alles andere gilt als unbekannt und nicht erneuerbar */
    energyCarriers: { renewable: string[]; fossil: string[] };
    location: { latitude: number; longitude: number };
    consumption: ConsumptionAssumptions;
    hydro: HydroAssumptions;
    bestTimes: { weightRenewable: number; weightPrice: number; weightPv: number; windowHours: number };
    market: { minPricedShare: number };
    scenario: {
      roundTripEfficiency: number;
      fallbackSpecificYield: number;
      /** Gedachtes Windrad des Gedankenspiels: Kennlinie und Abschlag */
      wind: {
        turbineKw: number;
        hubHeightM: number;
        maxTurbines: number;
        shearExponent: number;
        cutInMs: number;
        ratedMs: number;
        cutOutMs: number;
        lossFactor: number;
        /** Volllaststunden, die das Modell für das Referenzjahr ergibt; null ohne Wind im Referenzjahr */
        fullLoadHours: number | null;
        referenceYear: number | null;
        /** Einordnung des Werts aus der Config */
        note: string | null;
      };
    };
  };
}

export interface MunicipalUnit {
  /** null: Name im Register fehlt oder sagt nichts, Anzeige als „Anlage n“ */
  name: string | null;
  kwp: number;
  commissionedYear: number | null;
  estimatedAnnualKwh: number;
}

/** Kraft-Wärme-Kopplung der Stadt: installierte Leistung und Energieträger, keine Ertragsschätzung */
export interface MunicipalGenerationUnit {
  name: string | null;
  kw: number;
  commissionedYear: number | null;
  /** Energieträger laut MaStR, z. B. „Erdgas“ oder „Klärgas“ */
  fuel: string;
  renewable: boolean;
}

export interface Municipal {
  units: MunicipalUnit[];
  generationUnits: MunicipalGenerationUnit[];
  totals: { count: number; kwp: number; estimatedAnnualKwh: number };
  specificYieldKwhPerKwp: number;
  /** „config“ oder „reference-<Jahr>“ */
  specificYieldSource: string;
}

export interface Scenario {
  /** Referenzjahr; Stunde i beginnt am 1. Januar 00:00 UTC + i Stunden */
  year: number;
  /** Ertrag je kWp und Stunde (kWh) */
  pvPerKwp: number[];
  /** geschätzter Stromverbrauch der Stadt je Stunde (kW) */
  consumptionKw: number[];
  /** Ertrag eines gedachten Windrads je kW Nennleistung und Stunde (kWh); null, wenn das Wetterjahr keinen Wind enthält */
  windPerKw: number[] | null;
  /** hydroKw: erwarteter Jahresertrag der Wasserkraft als gleichmäßiges Band (kW), 0 ohne Anlagen */
  current: { pvKwp: number; pvUnits: number; storageKwh: number; storageUnits: number; hydroKw: number };
  assumptions: {
    roundTripEfficiency: number;
    strategy: string;
    gridCharging: boolean;
    /** null, wenn das Wetterjahr keinen Wind enthält */
    wind: { turbineKw: number; hubHeightM: number; maxTurbines: number; lossFactor: number } | null;
    /** null ohne Wasserkraftanlagen */
    hydro: (HydroAssumptions & { constant: true }) | null;
  };
}

export interface EvSharePoint {
  /** Berichtszeitpunkt des KBA als YYYY-MM */
  period: string;
  /** Anteil in Prozent */
  share: number;
}

export interface EvShareSeries {
  ags: string;
  name: string;
  points: EvSharePoint[];
}

export interface EvShare {
  /** erste Reihe = Schwabmünchen, danach die Nachbargemeinden */
  series: EvShareSeries[];
  fetchedAt: string | null;
  primaryAgs: string | null;
}

export type ChargingType = 'normal' | 'fast';

/** Live-Status eines Ladepunkts (MobiData BW); unknown auch, wenn der Ladepunkt seit 24 Stunden fehlt */
export type ChargePointStatus = 'available' | 'occupied' | 'outOfService' | 'unknown';

/** Ad-hoc-Preis eines Ladepunkts (MobiData BW); energy in €/kWh wie geliefert, netto außer bei taxIncluded */
export interface ChargePointPrice {
  energy: number;
  /** 7 oder 19; null, wenn die Quelle keine Steuer nennt */
  vatPercent: number | null;
  taxIncluded: boolean;
  /** Der Tarif rechnet zusätzlich nach Zeit ab (z. B. Blockiergebühr); der Betrag ist in der Quelle nicht verlässlich */
  timeFee: boolean;
  /** Stand des Tarifs beim Betreiber (JJJJ-MM-TT) */
  updatedAt: string;
}

export interface ChargingLive {
  available: number;
  occupied: number;
  outOfService: number;
  unknown: number;
  /** since: letzte Statusänderung, null bei unknown */
  points: { status: ChargePointStatus; since: string | null; powerKw: number | null; price: ChargePointPrice | null }[];
  /** ältester Abruf der Ladepunkte dieses Standorts */
  fetchedAt: string;
}

export interface ChargingLiveSource {
  name: string;
  /** letzter erfolgreicher Abruf, null wenn es noch keinen gab */
  fetchedAt: string | null;
}

export interface ChargingStationFeature {
  type: 'Feature';
  id: string;
  geometry: { type: 'Point'; coordinates: [number, number] };
  properties: {
    operator: string;
    street: string;
    postalCode: string;
    city: string;
    powerKw: number;
    chargePoints: number;
    connectors: string[];
    type: ChargingType;
    commissionedAt: string | null;
    /** register: aus dem Ladesäulenregister; live: nur aus den Live-Daten, ohne Hausnummer, Lage gerundet */
    origin: 'register' | 'live';
    live: ChargingLive | null;
  };
}

/** Anteile zwischen 0 und 1; null, wenn im Zeitraum keine passende Zeit vorliegt */
export interface ChargingUsageGroup {
  occupancy: number | null;
  availability: number | null;
  /** Auslastung je Stunde 0–23 (Ortszeit) */
  hours: (number | null)[];
}

export interface ChargingUsageStation {
  occupancy: number | null;
  availability: number | null;
  busiestHour: number | null;
}

/** Auslastung der Ladesäulen, gemittelt über höchstens 90 Tage; unter minDays Tagen ist ready false */
export interface ChargingUsage {
  ready: boolean;
  /** Datum, ab dem die Auswertung erscheint; null ohne Daten oder wenn ready */
  readyFrom: string | null;
  from: string | null;
  to: string | null;
  days: number;
  minDays: number;
  groups: Partial<Record<ChargingType, ChargingUsageGroup>>;
  /** je externalId eines Register-Standorts; Standorte nur aus den Live-Daten fehlen immer */
  stations: Record<string, ChargingUsageStation>;
}

/** Ladepunkte aller Standorte nach Status, einmal auf dem Server gezählt; die fünf Statusfelder ergeben chargePoints */
export interface ChargingTotals {
  /** je Standort die größere Zahl aus Register und Live-Daten */
  chargePoints: number;
  available: number;
  occupied: number;
  outOfService: number;
  /** mit Live-Eintrag, aber ohne Abruf seit 24 Stunden oder ohne gemeldeten Status */
  unknown: number;
  /** Ladepunkte, für die keine Quelle einen Live-Status liefert */
  withoutLive: number;
}

export interface ChargingStations {
  type: 'FeatureCollection';
  features: ChargingStationFeature[];
  totals: ChargingTotals;
  liveSource: ChargingLiveSource;
}

/** Stromampel von Energy-Charts; congestion = Netzengpass in der Region */
export type TrafficLightValue = 'green' | 'yellow' | 'red' | 'congestion';

export interface TrafficLightQuarter {
  start: string;
  light: TrafficLightValue;
}

export interface BestTimeHour {
  start: string;
  score: number | null;
  renewableShare: number | null;
  priceEurMwh: number | null;
  pvKw: number;
  /** schlechtester Wert der Viertelstunden, null ohne Daten (und immer für morgen) */
  trafficLight: TrafficLightValue | null;
}

export interface BestTimeDay {
  date: string;
  pending: boolean;
  /** Erneuerbaren-Anteil fehlt (Energy-Charts prognostiziert nur den laufenden Tag): nur Preis und Solar bewertet */
  withoutGridForecast: boolean;
  /** from/to: Uhrzeit für die Anzeige („24:00“ möglich); start/end: Zeitpunkte zum Zuordnen der Stunden */
  window: { from: string; to: string; start: string; end: string } | null;
  /** Viertelstunden der Stromampel, nur für heute */
  trafficLight: TrafficLightQuarter[];
  hours: BestTimeHour[];
}

export interface BestTimes {
  days: BestTimeDay[];
  updatedAt: string | null;
  attribution: string;
}

export interface MarketDay {
  date: string;
  complete: boolean;
  energyKwh: number;
  valueEur: number;
  negativeHours: number;
  negativeEnergyKwh: number;
  pricedShare: number;
}

export interface MarketMonth {
  month: string;
  energyKwh: number;
  valueEur: number;
  negativeHours: number;
  negativeEnergyKwh: number;
  days: number;
}

export interface Market {
  today: MarketDay | null;
  days: MarketDay[];
  months: MarketMonth[];
  updatedAt: string | null;
  attribution: string;
}

export interface RecordDay {
  day: string;
  energyKwh: number;
  corrected: boolean;
}

export interface Records {
  bestDay: RecordDay | null;
  peak: { day: string; kw: number; at: string } | null;
  longestGreen: { day: string; minutes: number; from: string; to: string } | null;
  months: { month: string; bestDay: string; energyKwh: number }[];
  years: { year: number; energyKwh: number; bestDay: string }[];
  milestones: { mwh: number; firstDay: string | null }[];
  today: { day: string; provisional: true; records: ('bestDay' | 'peak' | 'longestGreen')[] };
  /** null, solange kein CO₂-Faktor konfiguriert ist */
  co2: { yearTonnes: number } | null;
}

export type StatusLevel = 'green' | 'yellow' | 'red' | 'unknown';

export interface SourceState {
  key: string;
  label: string;
  level: StatusLevel;
  lastSuccessAt: string | null;
  lastRunAt: string | null;
  lastRunOk: boolean | null;
  dataUntil: string | null;
}

export interface StatusResponse {
  sources: SourceState[];
  checkedAt: string;
}

export interface Balcony {
  units: number;
  /** null, wenn sich daraus einzelne Geräte zurückrechnen ließen */
  kwp: number | null;
  /** Anteil an allen PV-Anlagen in Betrieb, nach Anzahl (0–1) */
  shareOfUnits: number;
  addedThisYear: number;
  minGroup: number;
  /** addedKwp ist null bei weniger als minGroup Geräten im Jahr */
  byYear: { year: number; added: number; addedKwp: number | null }[];
}

/** Eine Zeile von GET /api/months */
export interface MonthRow {
  /** JJJJ-MM */
  month: string;
  /** Abgeschlossene Tage mit Tageswert */
  days: number;
  daysInMonth: number;
  /** Jeder Tag des Monats liegt vor */
  complete: boolean;
  energyKwh: number;
}

/** GET /api/months: Monate mit Bericht, neuester zuerst */
export interface Months {
  months: MonthRow[];
}

/** GET /api/months/JJJJ-MM: Monatsbericht aus den Tageswerten des Dashboards */
export interface MonthReport extends MonthRow {
  previous: string | null;
  next: string | null;
  bestDay: { day: string; energyKwh: number } | null;
  peak: { kw: number; at: string } | null;
  /** Derselbe Monat des Vorjahres aus dem Referenzjahr des Jahresrückblicks (anderer Rechenweg) */
  lastYear: { month: string; energyKwh: number; source: string } | null;
  buildout: {
    /** Neue Solaranlagen ohne Balkonkraftwerke */
    addedUnits: number;
    /** null unter minGroup Anlagen */
    addedKwp: number | null;
    addedBalconyUnits: number;
    addedStorageUnits: number;
    /** null unter minGroup Speichern */
    addedStorageKwh: number | null;
    minGroup: number;
  };
  market: { days: number; valueEur: number; energyKwh: number; negativeHours: number; negativeEnergyKwh: number; attribution: string } | null;
  co2: { tonnes: number; factorYear: number } | null;
}

export interface ReviewYears {
  /** neuestes Jahr zuerst */
  years: number[];
}

export interface ReviewMonth {
  month: string;
  energyMwh: number;
}

export interface Review {
  year: number;
  energyMwh: number;
  previousYear: { year: number; energyMwh: number } | null;
  months: ReviewMonth[];
  bestMonth: ReviewMonth;
  worstMonth: ReviewMonth;
  buildout: {
    /** null, wenn der Wert eine einzelne Anlage verraten würde */
    addedKwp: number | null;
    addedUnits: number;
    /** null, wenn der Wert einen einzelnen Speicher verraten würde */
    addedStorageKwh: number | null;
    addedChargePoints: number;
    balcony: { added: number; addedKwp: number | null };
  };
  /** Wasserkraftanlagen, die am 31.12. des Jahres in Betrieb waren, mit erwartetem Jahresertrag; null ohne Anlagen */
  hydro: { units: number; capacityKw: number; annualMwh: number; fullLoadHours: number } | null;
  /** null, solange kein CO₂-Faktor konfiguriert ist; tonnes zählt nur Sonnenstrom, hydroTonnes die Wasserkraft */
  co2: { tonnes: number; hydroTonnes: number | null; factorYear: number } | null;
  /** null bei weniger als zwei KBA-Ständen im Jahr */
  evShare: { from: { period: string; sharePercent: number }; to: { period: string; sharePercent: number } } | null;
  source: string;
}

export interface HeatPumpDay {
  date: string;
  meanC: number;
  minC: number;
  maxC: number;
  /** null ohne Heizbedarf */
  copFloor: number | null;
  copRadiator: number | null;
  degreeDays: number;
}

export interface HeatPump {
  today: HeatPumpDay | null;
  tomorrow: HeatPumpDay | null;
  /** null am 1. des Monats; der Vorjahresvergleich nutzt nur Tage, die in beiden Jahren vollständig sind (null ohne solche Tage) */
  monthToDate: { from: string; to: string; degreeDays: number; previousYear: number | null; changePercent: number | null } | null;
  assumptions: {
    carnotEfficiency: number;
    flowTempFloor: number;
    flowTempRadiator: number;
    maxCop: number;
    indoorTemp: number;
    heatingLimit: number;
  };
}

/** Arten auf der Anlagenkarte (Werte wie in der API) */
export type PlantKind = 'pv-roof' | 'pv-ground' | 'hydro' | 'storage' | 'biomass' | 'thermal' | 'wind';

export interface PlantFeature {
  type: 'Feature';
  id: string;
  geometry: { type: 'Point'; coordinates: [number, number] };
  properties: {
    kind: PlantKind;
    kw: number;
    /** nur bei Speichern */
    kwh: number | null;
    /** „JJJJ-MM“ */
    commissioned: string | null;
    /** nur bei Organisationen, nie bei natürlichen Personen */
    name: string | null;
    municipal: boolean;
    /** Energieträger einer Anlage mit Kraft-Wärme-Kopplung („Erdgas“, „Klärgas“), sonst null */
    fuel: string | null;
    /** nach dem Energieträger aus dem MaStR; null bei Speichern */
    renewable: boolean | null;
  };
}

export interface Plants {
  type: 'FeatureCollection';
  features: PlantFeature[];
  /** alles in Betrieb, was nicht einzeln gezeigt wird, für das ganze Stadtgebiet */
  aggregate: {
    pv: { units: number; kw: number };
    storage: { units: number; kw: number; kwh: number };
    hydro: { units: number; kw: number };
    /** Kraft-Wärme-Kopplung und Wind; Leistung null, wenn es zu wenige Anlagen sind */
    generation: { units: number; kw: number | null };
  };
}

export interface CityMixGroup {
  /** chp-renewable: Kraft-Wärme-Kopplung mit Biomasse, Biogas, Klärgas; chp-fossil: alle übrige, vor allem Erdgas */
  key: 'solar' | 'hydro' | 'wind' | 'chp-renewable' | 'chp-fossil';
  label: string;
  /** Der Energieträger aus dem MaStR entscheidet, nicht der Anlagentyp */
  renewable: boolean;
  units: number;
  /** null, wenn die Gruppe zu klein ist und nicht alle ihre Anlagen einzeln auf der Anlagenkarte stehen */
  kw: number | null;
  share: number | null;
  /** nur bei Kraft-Wärme-Kopplung: Anlagen je Energieträger, nie eine Leistung */
  fuels?: { key: string; label: string; units: number }[];
}

/** GET /api/mix: installierte Leistung der Stadt nach Art der Erzeugung */
export interface CityMix {
  totalKw: number;
  /** nur Gruppen mit erneuerbarem Energieträger */
  renewableKw: number;
  renewableShare: number | null;
  groups: CityMixGroup[];
  solarNowKw: number | null;
  solarNowShareOfCapacity: number | null;
  minGroup: number;
  asOf: string | null;
}

export interface GridPriceHour {
  date: string;
  hour: number;
  price: number;
}

/** GET /api/grid/prices: Viertelstundenpreise der letzten 30 Tage und, sobald bekannt, von morgen; neuester Tag zuerst */
export interface GridPrices {
  unit: string;
  from: string;
  to: string;
  min: number | null;
  max: number | null;
  /** Untere Grenzen der Farbstufen in ct/kWh, aufsteigend (app.grid.price_steps) */
  steps: number[];
  /** Kennzahlen über die Tage bis heute (ohne morgen) */
  summary: {
    average: number | null;
    /** Stundenmittel; hour 13 = 13 bis 14 Uhr */
    cheapestHour: GridPriceHour | null;
    dearestHour: GridPriceHour | null;
    /** Jede Viertelstunde unter null zählt 0,25 */
    negativeHours: number;
  };
  /** Mittel je Viertelstunde über die Tage bis heute, dazu die Werte von heute */
  typicalDay: { slots: (number | null)[]; today: (number | null)[] };
  /** Schwelle der PV-Markierung als Anteil des Tagesmaximums (app.grid.price_sun_threshold) */
  sun: { threshold: number };
  days: {
    /** „JJJJ-MM-TT“ */
    date: string;
    /** „tomorrow“ steht nur dabei, wenn es für morgen schon Preise gibt, und dann an erster Stelle */
    kind: 'tomorrow' | 'today' | 'past';
    /** 1 = Montag … 7 = Sonntag */
    weekday: number;
    average: number | null;
    min: number | null;
    max: number | null;
    /** 96 Viertelstunden in Ortszeit, Index 0 = 00:00 Uhr; null = kein Wert */
    slots: (number | null)[];
    /** 24 Stundenmittel */
    hours: (number | null)[];
    /** Viertelstunden bzw. Stunden, in denen die geschätzte PV-Leistung der Stadt über der Schwelle lag */
    sunSlots: number[];
    sunHours: number[];
  }[];
  attribution: string;
}

export interface GridMixGroup {
  key: string;
  label: string;
  mw: number;
  share: number;
}

/** GET /api/grid/mix: Strommix Deutschland der jüngsten vollständigen Viertelstunde */
export interface GridMix {
  timestamp: string | null;
  totalMw: number | null;
  renewableShare: number | null;
  groups: GridMixGroup[];
  attribution: string;
}

/** GET /api/grid/frequency */
export interface GridFrequency {
  timestamp: string;
  hz: number;
  deviationMhz: number;
  minHz: number;
  maxHz: number;
  ageSeconds: number;
  scale: { minHz: number; maxHz: number; normalMhz: number; fullReserveMhz: number };
  attribution: string;
}

/** GET /api/now: die wichtigsten aktuellen Werte, flach; fehlende Werte sind null */
export interface Now {
  timestamp: string;
  pvKw: number | null;
  todayKwh: number | null;
  todayForecastKwh: number | null;
  installedKwp: number | null;
  /** Anteile von 0 bis 1 */
  selfSufficiencyNow: number | null;
  selfSufficiencyToday: number | null;
  priceCtKwh: number | null;
  trafficLight: 'green' | 'yellow' | 'red' | 'congestion' | null;
  attribution: string;
}

/** GET /api/openapi.json, soweit die Entwicklerseite es braucht */
export interface OpenApiDocument {
  openapi: string;
  info: { title: string };
  paths: Record<string, { get?: { summary?: string; parameters?: { name: string; in: string }[] } }>;
}

/** GET /api/comparison: installierte PV-Leistung je Einwohner für die Stadt, die Nachbargemeinden und den Landkreis */
export interface Comparison {
  /** In der Reihenfolge der Config; Gebiete ohne Summe fehlen. district: Landkreis, also Summe über seine Gemeinden */
  areas: { name: string; own: boolean; district: boolean; kwp: number; units: number; population: number; kwpPerCapita: number }[];
  /** Stichtag der Einwohnerzahlen (YYYY-MM-DD) */
  populationDate: string;
  populationSource: string;
  /** Stand der Summen aus dem Marktstammdatenregister; null vor dem ersten Import mit Summen */
  importedAt: string | null;
}

export interface HydroAssumptions {
  fullLoadHours: number;
  source: string;
}

/** GET /api/hydro: Wasserkraft als installierte Leistung und erwarteter Jahresertrag, nur als Summe; kein aktueller Wert */
export interface Hydro {
  units: number;
  capacityKw: number;
  /** Leistung × Volllaststunden */
  annualMwh: number;
  /** Anteil am Jahresstromverbrauch der Stadt (0–1) */
  consumptionShare: number | null;
  /** vermiedenes CO₂ des Jahresertrags in Tonnen; null ohne Emissionsfaktor */
  co2Tonnes: number | null;
  assumptions: HydroAssumptions;
}

/** Ein Tag der Prognosegüte: Erzeugung laut Wettermodell allein und nach der Satellitenkorrektur */
export interface AccuracyDay {
  /** YYYY-MM-DD */
  date: string;
  modelKwh: number;
  satelliteKwh: number;
  /** modelKwh ÷ satelliteKwh − 1 (positiv = Modell zu hoch); null, wenn der Satellit keine Erzeugung sah */
  deviation: number | null;
}

/** GET /api/accuracy: Wettermodell gegen Satellitenkorrektur je Tag; die letzten zwei Tage fehlen (Korrektur läuft noch) */
export interface Accuracy {
  /** So viele Tage reicht die Auswertung höchstens zurück */
  windowDays: number;
  days: AccuracyDay[];
  /** Nach Ertrag gewichtet; null, solange kein Tag vergleichbar ist */
  summary: {
    from: string;
    to: string;
    days: number;
    modelKwh: number;
    satelliteKwh: number;
    /** Σ(Modell − Satellit) ÷ Σ Satellit */
    bias: number;
    /** Σ|Modell − Satellit| ÷ Σ Satellit */
    meanAbsoluteDeviation: number;
    overestimatedDays: number;
  } | null;
}

/** GET /api/storage: Batteriespeicher über die Summe hinaus, nur Summen und Mediane */
export interface StorageDetails {
  /** Speicher in Betrieb */
  units: number;
  capacityKwh: number;
  powerKw: number;
  /** Median der nutzbaren Kapazität; null unter minGroup Speichern mit Kapazitätsangabe */
  medianKwh: number | null;
  /** Speicherkapazität je kWp Solarleistung in Betrieb; null ohne Solarleistung */
  kwhPerKwp: number | null;
  /** Anteil der Speicher, die das Register mit einer Solaranlage verknüpft (0–1) */
  linkedShare: number;
  minGroup: number;
  currentYear: number;
  /** Lückenlos vom ersten Speicher bis zum laufenden Jahr, nach Inbetriebnahmejahr */
  years: {
    year: number;
    added: number;
    medianKwh: number | null;
    /** Neue Solaranlagen ohne Balkonkraftwerke */
    addedPvUnits: number;
    /** Neue Speicher je 100 neue Solaranlagen; null ohne neue Solaranlage */
    perHundredPvUnits: number | null;
  }[];
}

/** GET /api/eeg-expiry: Solarleistung je letztem Förderjahr (Inbetriebnahmejahr + fundingYears), ohne Balkonkraftwerke */
export interface EegExpiry {
  fundingYears: number;
  /** Anlagen von vor dem EEG zählen ab diesem Jahr */
  startYear: number;
  currentYear: number;
  totalKwp: number;
  totalUnits: number;
  /** Lückenlos vom ersten bis zum letzten Förderende; die Förderung endet am 31.12. des Jahres */
  years: { year: number; kwp: number; units: number }[];
  /** Förderung vor dem laufenden Jahr beendet */
  expired: { kwp: number; units: number };
  /** Förderung endet im laufenden Jahr bis einschließlich untilYear */
  outlook: { untilYear: number; kwp: number; units: number };
}

export type OrientationGroupKey = 'south' | 'southEastWest' | 'eastWest' | 'other' | 'unknown';

/** Form einer Tageskurve; Werte bezogen auf die Spitze der Südausrichtung (= 1) */
export interface OrientationShape {
  peak: number;
  /** Ortszeit HH:MM */
  peakTime: string | null;
  /** Stunden mit mindestens der Hälfte der eigenen Spitze */
  halfPeakHours: number;
}

/** GET /api/orientation: Leistung nach Hauptausrichtung und die Tageskurve der Mischung gegen reine Südausrichtung */
export interface OrientationData {
  totalKwp: number;
  groups: { key: OrientationGroupKey; kwp: number; units: number; share: number }[];
  /** Wolkenloser Vergleichstag aus einem einfachen Klarhimmel-Modell; null vor dem ersten Import */
  profile: {
    date: string;
    southTilt: number;
    points: { time: string; fleet: number; south: number }[];
    fleet: OrientationShape;
    south: OrientationShape;
    /** Tagesertrag der Mischung ÷ Tagesertrag der Südausrichtung */
    energyRatio: number;
  } | null;
}
