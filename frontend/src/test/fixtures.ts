import { vi } from 'vitest';
import type { Accuracy, EegExpiry, StorageDetails, MonthReport, Months, OrientationData, Comparison, GridForecast, SolarShare, CityMix, Hydro, Now, OpenApiDocument, GridFrequency, GridMix, GridPrices, Balcony, PlantFeature, Plants, HeatPump, Review, ReviewYears, BestTimeHour, BestTimes, Buildout, ChargingStationFeature, ChargingStations, ChargingUsage, EvShare, Generation, LatestChanges, Market, MarketDay, Meta, Municipal, Records, Scenario, Segments, StatusResponse, Summary, TrafficLightQuarter, TrafficLightValue } from '../api/types';

const quarter = (day: string, index: number): string => {
  const minutes = index * 15;
  const hh = String(Math.floor(minutes / 60)).padStart(2, '0');
  const mm = String(minutes % 60).padStart(2, '0');
  return `${day}T${hh}:${mm}:00+01:00`;
};

const bell = (index: number, peak: number): number => {
  const hour = index / 4;
  return hour > 8 && hour < 16.5 ? Math.round(peak * Math.sin((Math.PI * (hour - 8)) / 8.5)) : 0;
};

export const generation: Generation = {
  date: '2026-12-17',
  now: '2026-12-17T12:00:00+01:00',
  points: Array.from({ length: 96 }, (_, index) => ({ time: quarter('2026-12-17', index), kw: bell(index, 9000), forecast: index > 48 })),
  previous: Array.from({ length: 96 }, (_, index) => ({ time: quarter('2026-12-16', index), kw: bell(index, 3000) })),
  totals: { kwh: 48_000, kwhSoFar: 21_000, previousKwh: 16_000, peakKw: 9000, peakTime: '2026-12-17T12:15:00+01:00' },
};

/** Prognose Deutschland: Solar je Viertelstunde (Spitze 40.000 MW um 12:00), Last nur zur vollen Stunde (Spitze 60.000 MW um 18:00) */
export const gridForecast: GridForecast = {
  date: '2026-12-17',
  fetchedAt: '2026-12-17T11:30:00+01:00',
  points: Array.from({ length: 96 }, (_, index) => ({
    time: quarter('2026-12-17', index),
    solarMw: bell(index, 40_000),
    loadMw: index % 4 === 0 ? 40_000 + (20_000 * Math.min(index, 72)) / 72 : null,
  })),
  source: 'Energy-Charts / Fraunhofer ISE (CC BY 4.0)',
};

export const summary: Summary = {
  pv: { installedKwp: 25_137.5, unitCount: 2045, addedKwpThisYear: 2384, addedUnitsThisYear: 211 },
  storage: { capacityKwh: 25_955.2, unitCount: 898, addedKwhThisYear: 1210, addedUnitsThisYear: 120 },
  charging: { stationCount: 4, chargePointCount: 9, fastChargePointCount: 4, totalPowerKw: 677, addedChargePointsThisYear: 2 },
  live: {
    currentKw: 8412,
    timestamp: '2026-12-17T12:00:00+01:00',
    todayKwhSoFar: 21_000,
    todayKwhForecast: 48_000,
    yesterdayKwh: 16_000,
    peakKwToday: 9000,
    greenCharging: true,
  },
  consumption: { nowKw: 10_250, shareNow: 0.8207, shareToday: 0.4123 },
  dataStatus: { stale: false, problems: [] },
  year: 2026,
};

export const latestChanges: LatestChanges = {
  importedAt: '2026-12-17',
  comparedTo: '2026-12-10',
  minGroup: 3,
  pv: { added: 12, addedKwp: 84.2, removed: 2, removedKwp: null },
  balcony: { added: 5 },
  storage: { added: 7, addedKwh: 63, removed: 0, removedKwh: null },
};

export const buildout: Buildout = {
  years: [2004, 2010, 2023, 2025, 2026].map((year, index) => ({
    year,
    addedKwp: [10, 240.8, 3622, 1459, 2384][index] ?? 0,
    cumulativeKwp: [10, 1500, 18_000, 22_750, 25_137.5][index] ?? 0,
    addedUnits: [1, 20, 300, 150, 211][index] ?? 0,
    cumulativeUnits: [1, 120, 1600, 1834, 2045][index] ?? 0,
    addedStorageKwh: [0, 0, 900, 700, 1210][index] ?? 0,
    cumulativeStorageKwh: [0, 0, 23_000, 24_700, 25_955.2][index] ?? 0,
    addedChargingKw: [0, 22, 44, 0, 600][index] ?? 0,
    cumulativeChargingKw: [0, 22, 66, 66, 666][index] ?? 0,
    addedChargePoints: [0, 2, 2, 0, 4][index] ?? 0,
    cumulativeChargePoints: [0, 2, 4, 4, 8][index] ?? 0,
  })),
  latestChanges,
};

export const segments: Segments = {
  totalKwp: 25_137.5,
  usage: [
    { key: 'household', kwp: 12_131.8, units: 1375, share: 0.4826 },
    { key: 'commercial', kwp: 6455.4, units: 147, share: 0.2568 },
    { key: 'agriculture', kwp: 2391.9, units: 86, share: 0.0952 },
    { key: 'public', kwp: 720, units: 15, share: 0.0286 },
  ],
  location: [
    { key: 'building', kwp: 24_829.6, units: 1752, share: 0.9877 },
    { key: 'balcony', kwp: 307.9, units: 293, share: 0.0122 },
  ],
};

const hydroAssumptions: Hydro['assumptions'] = {
  fullLoadHours: 4132,
  source: 'Energienutzungsplan (bifa, 27.03.2025), Tabelle 29: 21.361 MWh/a bei 5.170 kW',
};

export const hydro: Hydro = {
  units: 6,
  capacityKw: 2760,
  annualMwh: 11404,
  consumptionShare: 0.1491,
  co2Tonnes: 3923,
  assumptions: hydroAssumptions,
};

export const solarShare: SolarShare = {
  timestamp: '2026-06-20T13:45:00+02:00',
  city: { share: 0.38 },
  germany: { share: 0.24 },
  source: 'Energy-Charts / Fraunhofer ISE (CC BY 4.0), eigene Schätzung',
};

export const meta: Meta = {
  co2: { gramsPerKwh: 400, year: 2024, source: 'Umweltbundesamt, Strommix', url: 'https://www.umweltbundesamt.de' },
  equivalents: [
    { key: 'household_day', kwh: 8.2, source: 'Annahme: Durchschnittshaushalt mit 3.000 kWh im Jahr' },
    { key: 'ev_100km', kwh: 18, source: 'ADAC Ecotest, Mittelwert inkl. Ladeverluste' },
    { key: 'coffee', kwh: 0.025, source: 'Annahme' },
    { key: 'phone_charge', kwh: 0.015, source: 'Annahme' },
  ],
  sources: [
    { key: 'kba', name: 'Pkw mit Elektroantrieb (Gemeinden)', publisher: 'Kraftfahrt-Bundesamt', url: 'https://www.kba.de', license: 'DL-DE-BY-2.0' },
    { key: 'mastr', name: 'Marktstammdatenregister', publisher: 'Bundesnetzagentur', url: 'https://www.marktstammdatenregister.de', license: 'DL-DE-BY-2.0' },
    { key: 'charging', name: 'Ladesäulenregister', publisher: 'Bundesnetzagentur', url: 'https://www.bundesnetzagentur.de', license: 'CC BY 4.0' },
    { key: 'open-meteo', name: 'Open-Meteo', publisher: 'Open-Meteo.com', url: 'https://open-meteo.com', license: 'CC BY 4.0' },
    {
      key: 'satellite',
      name: 'Satellitendaten EUMETSAT LSA SAF',
      publisher: 'EUMETSAT, über Open-Meteo.com',
      url: 'https://lsa-saf.eumetsat.int',
      license: 'CC BY 4.0 (Open-Meteo)',
    },
    {
      key: 'consumption',
      name: 'Stromverbrauch (Datenstand 2022)',
      publisher: 'Interkommunaler Energienutzungsplan Lech-Wertach, bifa Umweltinstitut, 2025',
      url: 'https://schwabmuenchen.de/wp-content/uploads/2025/06/550629_bifa_iENP_KWP_LechWertach_Gem-einden_Gemeindeteil-Schwabmuenchen.pdf',
      license: 'Veröffentlichung der Stadt Schwabmünchen',
    },
    {
      key: 'load-profiles',
      name: 'Standardlastprofile Strom 2025 (H25, G25)',
      publisher: 'BDEW',
      url: 'https://www.bdew.de/energie/standardlastprofile-strom/',
      license: 'Nutzung freigegeben',
    },
  ],
  imports: {
    mastr: { lastSuccessAt: '2026-12-14T03:10:00+01:00', lastRunAt: '2026-12-14T03:10:00+01:00', lastStatus: 'success' },
    charging: { lastSuccessAt: null, lastRunAt: null, lastStatus: null },
    irradiance: { lastSuccessAt: '2026-12-17T12:00:00+01:00', lastRunAt: '2026-12-17T12:00:00+01:00', lastStatus: 'success' },
    evShare: { lastSuccessAt: '2026-12-01T03:00:00+01:00', lastRunAt: '2026-12-01T03:00:00+01:00', lastStatus: 'success' },
  },
  assumptions: {
    performanceRatio: 0.8,
    fallbackAzimuth: 0,
    fallbackTilt: 30,
    trackedTilt: 35,
    trackedFactor: 1.2,
    greenThreshold: 0.6,
    fallbackShare: 0.028,
    energyCarriers: {
      renewable: ['Sonne', 'Wasser', 'Wind', 'Biomasse'],
      fossil: ['Erdgas', 'Heizöl und andere Mineralölprodukte', 'Steinkohle', 'Braunkohle', 'nicht biogener Abfall'],
    },
    location: { latitude: 48.1789, longitude: 10.7578 },
    hydro: hydroAssumptions,
    consumption: {
      householdsMwh: 17_300,
      commercialMwh: 56_800,
      municipalMwh: 2_400,
      annualMwh: 76_500,
      commercialBandShare: 0.5,
      dataYear: 2022,
      reportRenewableShare: 0.44,
    },
    bestTimes: { weightRenewable: 0.5, weightPrice: 0.3, weightPv: 0.2, windowHours: 3 },
    market: { minPricedShare: 0.95 },
    scenario: {
      roundTripEfficiency: 0.9,
      fallbackSpecificYield: 950,
      wind: {
        turbineKw: 5500,
        hubHeightM: 160,
        maxTurbines: 5,
        shearExponent: 0.2,
        cutInMs: 3,
        ratedMs: 11,
        cutOutMs: 25,
        lossFactor: 0.85,
        fullLoadHours: 1292,
        referenceYear: 2025,
        note: 'Das ist vorsichtig gerechnet.',
      },
    },
  },
};

const station = (id: string, type: 'normal' | 'fast', powerKw: number, chargePoints: number, coordinates: [number, number], operator: string): ChargingStationFeature => ({
  type: 'Feature',
  id,
  geometry: { type: 'Point', coordinates },
  properties: {
    operator,
    street: 'Musterstraße 1',
    postalCode: '86830',
    city: 'Schwabmünchen',
    powerKw,
    chargePoints,
    connectors: type === 'fast' ? ['DC Kupplung Combo', 'DC CHAdeMO'] : ['AC Typ 2 Steckdose'],
    type,
    commissionedAt: type === 'fast' ? '2024-07-01' : null,
    origin: 'register',
    live: null,
  },
});

/** Letzter Abruf des Live-Status in den Fixtures */
export const LIVE_FETCHED_AT = '2026-12-17T11:55:00+01:00';

export const chargingStations: ChargingStations = {
  type: 'FeatureCollection',
  features: [
    {
      ...station('900002', 'fast', 600, 4, [10.7651, 48.1895], 'Muster Schnellladen GmbH'),
      properties: {
        ...station('900002', 'fast', 600, 4, [10.7651, 48.1895], 'Muster Schnellladen GmbH').properties,
        live: {
          available: 1,
          occupied: 1,
          outOfService: 0,
          unknown: 0,
          points: [
            {
              status: 'available',
              since: '2026-12-17T10:30:00+01:00',
              powerKw: 150,
              price: { energy: 0.66, vatPercent: 19, taxIncluded: false, timeFee: false, updatedAt: '2026-11-18' },
            },
            {
              status: 'occupied',
              since: '2026-12-16T18:00:00+01:00',
              powerKw: 150,
              price: { energy: 0.66, vatPercent: 19, taxIncluded: false, timeFee: false, updatedAt: '2026-11-18' },
            },
          ],
          fetchedAt: LIVE_FETCHED_AT,
        },
      },
    },
    station('900003', 'normal', 44, 2, [10.7489, 48.1731], 'Beispiel Energie GmbH'),
    station('900004', 'normal', 11, 1, [10.7081, 48.1642], 'Dorfladen Schwabegg eG'),
    {
      type: 'Feature',
      id: 'live-L2',
      geometry: { type: 'Point', coordinates: [10.77, 48.185] },
      properties: {
        operator: 'eCarUp AG',
        street: 'Lindenweg',
        postalCode: '',
        city: '',
        powerKw: 11,
        chargePoints: 1,
        connectors: [],
        type: 'normal',
        commissionedAt: null,
        origin: 'live',
        live: {
          available: 0,
          occupied: 0,
          outOfService: 1,
          unknown: 0,
          points: [{ status: 'outOfService', since: '2026-12-15T09:00:00+01:00', powerKw: 11, price: null }],
          fetchedAt: LIVE_FETCHED_AT,
        },
      },
    },
  ],
  totals: { chargePoints: 8, available: 1, occupied: 1, outOfService: 1, unknown: 0, withoutLive: 5 },
  liveSource: { name: 'MobiData BW', fetchedAt: LIVE_FETCHED_AT },
};

const pad = (value: number): string => String(value).padStart(2, '0');

/** Ampel der Fixture: 11–14 Uhr grün, 17 Uhr rot, 18:00 Netzengpass (Rest der Stunde rot), sonst gelb */
const fixtureLight = (hour: number): TrafficLightValue =>
  hour >= 11 && hour < 14 ? 'green' : hour === 17 ? 'red' : hour === 18 ? 'congestion' : 'yellow';

const trafficLightQuarters = (day: string, missing: number[]): TrafficLightQuarter[] =>
  Array.from({ length: 96 }, (_, index) => ({ hour: Math.floor(index / 4), minute: (index % 4) * 15 }))
    .filter(({ hour }) => !missing.includes(hour))
    .map(({ hour, minute }) => ({
      start: `${day}T${pad(hour)}:${pad(minute)}:00+01:00`,
      light: hour === 18 && minute > 0 ? 'red' : fixtureLight(hour),
    }));

const bestTimeHours = (day: string, windowFrom: number | null, missing: number[] = [], withLights = false): BestTimeHour[] =>
  Array.from({ length: 24 }, (_, hour) => {
    const good = windowFrom !== null && hour >= windowFrom && hour < windowFrom + 3;
    const empty = missing.includes(hour);
    return {
      start: `${day}T${pad(hour)}:00:00+01:00`,
      score: empty ? null : good ? 0.82 : 0.3,
      renewableShare: empty ? null : good ? 80 : 40,
      priceEurMwh: empty ? null : good ? 60 : 120,
      pvKw: good ? 250 : 0,
      trafficLight: withLights && !empty ? fixtureLight(hour) : null,
    };
  });

export const bestTimes: BestTimes = {
  days: [
    { date: '2026-12-17', pending: false, withoutGridForecast: false, window: { from: '11:00', to: '14:00', start: '2026-12-17T11:00:00+01:00', end: '2026-12-17T14:00:00+01:00' }, trafficLight: trafficLightQuarters('2026-12-17', [2]), hours: bestTimeHours('2026-12-17', 11, [2], true) },
    { date: '2026-12-18', pending: true, withoutGridForecast: false, window: null, trafficLight: [], hours: [] },
  ],
  updatedAt: '2026-12-17T12:00:00+01:00',
  attribution: 'Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts. Erneuerbaren-Anteil: Energy-Charts / Fraunhofer ISE (CC BY 4.0)',
};

const marketDay = (date: string, valueEur: number, negativeHours = 0, complete = true): MarketDay => ({
  date,
  complete,
  energyKwh: 10_000,
  valueEur,
  negativeHours,
  negativeEnergyKwh: negativeHours > 0 ? 6200 : 0,
  pricedShare: complete ? 1 : 0.9,
});

export const market: Market = {
  today: marketDay('2026-12-17', 452.1, 4, false),
  days: [marketDay('2026-12-15', 980), marketDay('2026-12-16', 700, 0, false), marketDay('2026-12-17', 452.1, 4, false)],
  months: [{ month: '2026-12', energyKwh: 30_000, valueEur: 2132.1, negativeHours: 4, negativeEnergyKwh: 6200, days: 3 }],
  updatedAt: '2026-12-17T12:00:00+01:00',
  attribution: 'Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts',
};

export const municipal: Municipal = {
  units: [{ name: 'PV Grundschule', kwp: 49.5, commissionedYear: 2012, estimatedAnnualKwh: 47_030 }],
  generationUnits: [
    { name: 'BHKW Kläranlage', kw: 50, commissionedYear: 2020, fuel: 'Klärgas', renewable: true },
    { name: 'BHKW Hallenbad', kw: 49.2, commissionedYear: 2026, fuel: 'Erdgas', renewable: false },
    { name: null, kw: 100, commissionedYear: null, fuel: 'Erdgas', renewable: false },
  ],
  totals: { count: 1, kwp: 49.5, estimatedAnnualKwh: 47_030 },
  specificYieldKwhPerKwp: 950,
  specificYieldSource: 'config',
};

const SCENARIO_DAY_PV = [0, 0, 0, 0, 0, 0, 0, 0, 0.05, 0.15, 0.25, 0.3, 0.3, 0.25, 0.15, 0.05, 0, 0, 0, 0, 0, 0, 0, 0];

export const scenario: Scenario = {
  year: 2025,
  pvPerKwp: [...SCENARIO_DAY_PV, ...SCENARIO_DAY_PV],
  consumptionKw: new Array<number>(48).fill(9000),
  current: { pvKwp: 25_100, pvUnits: 2045, storageKwh: 26_000, storageUnits: 898, hydroKw: 1301.9 },
  // Wind weht in diesem Testjahr gleichmäßig, auch nachts
  windPerKw: new Array<number>(48).fill(0.3),
  assumptions: {
    roundTripEfficiency: 0.9,
    strategy: 'greedy',
    gridCharging: false,
    wind: { turbineKw: 5500, hubHeightM: 160, maxTurbines: 5, lossFactor: 0.85 },
    hydro: { ...hydroAssumptions, constant: true },
  },
};

/** Stadt ohne Wasserkraft */
export const scenarioWithoutHydro: Scenario = {
  ...scenario,
  current: { ...scenario.current, hydroKw: 0 },
  assumptions: { ...scenario.assumptions, hydro: null },
};

/** Referenzjahr, das vor dem Wind gebaut wurde */
export const scenarioWithoutWind: Scenario = {
  ...scenario,
  windPerKw: null,
  assumptions: { ...scenario.assumptions, wind: null },
};

export const evShare: EvShare = {
  series: [
    {
      ags: '09772200',
      name: 'Schwabmünchen',
      points: [
        { period: '2023-01', share: 3.7 },
        { period: '2026-10', share: 8.2 },
      ],
    },
    { ags: '09772125', name: 'Bobingen', points: [{ period: '2026-10', share: 7.4 }] },
    { ags: '09772163', name: 'Königsbrunn', points: [] },
  ],
  fetchedAt: '2026-12-01',
  primaryAgs: '09772200',
};

export const records: Records = {
  bestDay: { day: '2026-06-21', energyKwh: 148200, corrected: true },
  peak: { day: '2026-06-14', kw: 18400, at: '2026-06-14T13:15:00+02:00' },
  longestGreen: { day: '2026-05-30', minutes: 375, from: '2026-05-30T10:15:00+02:00', to: '2026-05-30T16:30:00+02:00' },
  months: [
    { month: '2026-05', bestDay: '2026-05-30', energyKwh: 139000 },
    { month: '2026-06', bestDay: '2026-06-21', energyKwh: 148200 },
  ],
  years: [{ year: 2026, energyKwh: 24100000, bestDay: '2026-06-21' }],
  milestones: [
    { mwh: 50, firstDay: '2026-03-02' },
    { mwh: 150, firstDay: null },
  ],
  today: { day: '2026-12-17', provisional: true, records: [] },
  co2: null,
};

export const status: StatusResponse = {
  checkedAt: '2026-12-17T12:00:00+01:00',
  sources: [
    { key: 'mastr', label: 'Anlagen (Marktstammdatenregister)', level: 'green', lastSuccessAt: '2026-12-14T03:00:00+01:00', lastRunAt: '2026-12-14T03:00:00+01:00', lastRunOk: true, dataUntil: null },
    { key: 'irradiance', label: 'Einstrahlung (Open-Meteo)', level: 'yellow', lastSuccessAt: '2026-12-17T11:20:00+01:00', lastRunAt: '2026-12-17T11:45:00+01:00', lastRunOk: false, dataUntil: null },
    { key: 'evShare', label: 'E-Auto-Anteil (Kraftfahrt-Bundesamt)', level: 'red', lastSuccessAt: null, lastRunAt: '2026-12-05T04:37:00+01:00', lastRunOk: false, dataUntil: null },
    { key: 'prices', label: 'Strompreise und Erneuerbaren-Anteil (Energy-Charts)', level: 'unknown', lastSuccessAt: null, lastRunAt: null, lastRunOk: null, dataUntil: null },
  ],
};

export const balcony: Balcony = {
  units: 412,
  kwp: 318.4,
  shareOfUnits: 0.2015,
  addedThisYear: 97,
  minGroup: 3,
  byYear: [
    { year: 2023, added: 61, addedKwp: 44.2 },
    { year: 2024, added: 180, addedKwp: 140.1 },
    { year: 2025, added: 2, addedKwp: null },
    { year: 2026, added: 97, addedKwp: 80.3 },
  ],
};

const MONTH_MWH = [640.2, 1210.5, 2105.0, 2890.3, 3510.8, 3900.1, 3850.4, 3320.9, 2480.6, 1530.2, 720.3, 410.7];

export const review: Review = {
  year: 2025,
  energyMwh: 26570.0,
  previousYear: { year: 2024, energyMwh: 24100.0 },
  months: MONTH_MWH.map((energyMwh, index) => ({ month: `2025-${String(index + 1).padStart(2, '0')}`, energyMwh })),
  bestMonth: { month: '2025-06', energyMwh: 3900.1 },
  worstMonth: { month: '2025-12', energyMwh: 410.7 },
  buildout: { addedKwp: 3100.4, addedUnits: 310, addedStorageKwh: 2900.0, addedChargePoints: 8, balcony: { added: 120, addedKwp: 95.2 } },
  hydro: { units: 6, capacityKw: 2760, annualMwh: 11404, fullLoadHours: 4132 },
  co2: { tonnes: 9140.1, hydroTonnes: null, factorYear: 2025 },
  evShare: { from: { period: '2025-01-01', sharePercent: 2.9 }, to: { period: '2026-01-01', sharePercent: 4.1 } },
  source: 'Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur',
};

export const reviewYears: ReviewYears = { years: [2025, 2024] };

export const heatPump: HeatPump = {
  today: { date: '2026-12-17', meanC: 1.8, minC: -2.1, maxC: 5.0, copFloor: 4.2, copRadiator: 2.8, degreeDays: 18.2 },
  tomorrow: { date: '2026-12-18', meanC: 3.0, minC: 0.4, maxC: 6.1, copFloor: 4.4, copRadiator: 2.9, degreeDays: 17.0 },
  monthToDate: { from: '2026-12-01', to: '2026-12-16', degreeDays: 290.4, previousYear: 270.1, changePercent: 7.5 },
  assumptions: { carnotEfficiency: 0.45, flowTempFloor: 35, flowTempRadiator: 55, maxCop: 7, indoorTemp: 20, heatingLimit: 15 },
};

const plant = (id: string, coordinates: [number, number], properties: PlantFeature['properties']): PlantFeature => ({
  type: 'Feature',
  id,
  geometry: { type: 'Point', coordinates },
  properties,
});

export const plants: Plants = {
  type: 'FeatureCollection',
  features: [
    plant('SEE900000000303', [10.7612, 48.1731], { kind: 'pv-ground', kw: 400, kwh: null, commissioned: '2022-05', name: null, municipal: false, fuel: null, renewable: true }),
    plant('SEE900000000301', [10.7601, 48.1711], { kind: 'pv-roof', kw: 120, kwh: null, commissioned: '2021-03', name: 'Stadt Schwabmünchen', municipal: true, fuel: null, renewable: true }),
    plant('SEE900000000201', [10.7522, 48.1801], { kind: 'hydro', kw: 160, kwh: null, commissioned: '1952-06', name: 'Fiktive Wasserkraft GmbH', municipal: false, fuel: null, renewable: true }),
    plant('SEE900000000105', [10.76, 48.1755], { kind: 'storage', kw: 250, kwh: 500, commissioned: '2025-05', name: null, municipal: false, fuel: null, renewable: null }),
    plant('SEE900000000502', [10.78, 48.182], { kind: 'thermal', kw: 600, kwh: null, commissioned: '2015-03', name: 'Fiktiv Wärme GmbH', municipal: false, fuel: 'Erdgas', renewable: false }),
    plant('SEE900000000501', [10.781, 48.181], { kind: 'biomass', kw: 50, kwh: null, commissioned: '2008-11', name: 'Fiktiv Wärme GmbH', municipal: false, fuel: 'Klärgas', renewable: true }),
  ],
  aggregate: {
    pv: { units: 1980, kw: 18240.5 },
    storage: { units: 902, kw: 7100, kwh: 9800.4 },
    hydro: { units: 3, kw: 62 },
    generation: { units: 18, kw: 4330 },
  },
};

export const now: Now = {
  timestamp: '2026-12-17T12:00:00+01:00',
  pvKw: 3412,
  todayKwh: 4210,
  todayForecastKwh: 9800,
  installedKwp: 25100,
  selfSufficiencyNow: 0.38,
  selfSufficiencyToday: 0.21,
  priceCtKwh: 9.4,
  trafficLight: 'green',
  attribution: 'SingoldStrom (Schätzung aus Marktstammdatenregister und Open-Meteo). Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts',
};

export const openApi: OpenApiDocument = {
  openapi: '3.1.0',
  info: { title: 'SingoldStrom API' },
  paths: {
    '/api/now': { get: { summary: 'Die wichtigsten aktuellen Werte in einer flachen Antwort' } },
    '/api/generation': {
      get: { summary: 'Geschätzte PV-Erzeugung eines Tages in Viertelstunden', parameters: [{ name: 'date', in: 'query' }] },
    },
    '/api/review/{year}': { get: { summary: 'Jahresrückblick', parameters: [{ name: 'year', in: 'path' }] } },
  },
};

export const cityMix: CityMix = {
  totalKw: 28550,
  renewableKw: 23550,
  renewableShare: 0.825,
  groups: [
    { key: 'solar', label: 'Sonne', renewable: true, units: 2100, kw: 23500, share: 0.823 },
    { key: 'hydro', label: 'Wasserkraft', renewable: true, units: 2, kw: null, share: null },
    {
      key: 'chp-renewable',
      label: 'Kraft-Wärme-Kopplung (Biomasse, Biogas, Klärgas)',
      renewable: true,
      units: 1,
      kw: 50,
      share: 0.002,
      fuels: [{ key: 'biomass', label: 'Klärgas', units: 1 }],
    },
    {
      key: 'chp-fossil',
      label: 'Kraft-Wärme-Kopplung (Erdgas)',
      renewable: false,
      units: 19,
      kw: 5000,
      share: 0.175,
      fuels: [
        { key: 'natural_gas', label: 'Erdgas', units: 18 },
        { key: 'other_gas', label: 'andere Gase', units: 1 },
      ],
    },
  ],
  solarNowKw: 3525,
  solarNowShareOfCapacity: 0.15,
  minGroup: 3,
  asOf: '2026-12-17T20:56:00+01:00',
};

type PriceDayFixture = GridPrices['days'][number];

/** Tag aus 96 Werten, mit denselben abgeleiteten Feldern wie die API (Mittel, Min, Max, Stundenmittel) */
const priceDayOf = (date: string, weekday: number, slots: (number | null)[], kind: PriceDayFixture['kind'] = 'past', sunSlots: number[] = [], sunHours: number[] = []): PriceDayFixture => {
  const mean = (values: (number | null)[]): number | null => {
    const present = values.filter((value): value is number => value !== null);
    return present.length === 0 ? null : Math.round((present.reduce((sum, value) => sum + value, 0) / present.length) * 10) / 10;
  };
  const present = slots.filter((value): value is number => value !== null);
  return {
    date,
    kind,
    weekday,
    average: mean(slots),
    min: present.length === 0 ? null : Math.min(...present),
    max: present.length === 0 ? null : Math.max(...present),
    slots,
    hours: Array.from({ length: 24 }, (_, hour) => mean(slots.slice(hour * 4, hour * 4 + 4))),
    sunSlots,
    sunHours,
  };
};

const priceDay = (date: string, weekday: number, fill: number | null, kind: PriceDayFixture['kind'] = 'past'): PriceDayFixture =>
  priceDayOf(date, weekday, Array.from({ length: 96 }, () => fill), kind);

// 17.12.: 13:15 Uhr negativ, 18:00 Uhr teuer, 02:00 Uhr ohne Wert; viel Sonne von 11:45 bis 13:30 Uhr
const priceToday = priceDayOf(
  '2026-12-17',
  4,
  Array.from({ length: 96 }, (_, index) => (index === 53 ? -4.2 : index === 72 ? 31 : index === 8 ? null : 10)),
  'today',
  [47, 48, 49, 50, 51, 52, 53],
  [12],
);

/** Stand wie in den übrigen Fixtures: Donnerstag, 17.12.2026 */
export const gridPrices: GridPrices = {
  unit: 'ct/kWh',
  from: '2026-12-15',
  to: '2026-12-17',
  min: -4.2,
  max: 31,
  steps: [0, 5, 10, 15, 20, 30],
  summary: {
    average: 11.3,
    cheapestHour: { date: '2026-12-17', hour: 13, price: 6.5 },
    dearestHour: { date: '2026-12-17', hour: 18, price: 15.3 },
    negativeHours: 0.25,
  },
  typicalDay: {
    slots: Array.from({ length: 96 }, (_, index) => (index === 53 ? 4.2 : index === 72 ? 21.8 : index === 8 ? 12.5 : 11.3)),
    today: priceToday.slots,
  },
  sun: { threshold: 0.5 },
  days: [priceToday, priceDay('2026-12-16', 3, 12.5), priceDay('2026-12-15', 2, null)],
  attribution: 'Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts',
};

/** Wie gridPrices, dazu morgen (Freitag) und zurück bis zum Wochenende davor */
export const gridPricesWithTomorrow: GridPrices = {
  ...gridPrices,
  from: '2026-12-12',
  days: [priceDay('2026-12-18', 5, 7, 'tomorrow'), ...gridPrices.days, priceDay('2026-12-14', 1, 8), priceDay('2026-12-13', 7, 3), priceDay('2026-12-12', 6, 4)],
};

export const gridMix: GridMix = {
  timestamp: '2026-12-17T11:15:00+01:00',
  totalMw: 50000,
  renewableShare: 0.6,
  groups: [
    { key: 'solar', label: 'Sonne', mw: 5000, share: 0.1 },
    { key: 'hydro', label: 'Wasser', mw: 1000, share: 0.02 },
    { key: 'wind', label: 'Wind', mw: 20000, share: 0.4 },
    { key: 'biomass', label: 'Biomasse', mw: 4000, share: 0.08 },
    { key: 'coal', label: 'Kohle', mw: 10000, share: 0.2 },
    { key: 'gas', label: 'Erdgas', mw: 8000, share: 0.16 },
    { key: 'other', label: 'Sonstige', mw: 2000, share: 0.04 },
  ],
  attribution: 'Energy-Charts / Fraunhofer ISE (CC BY 4.0)',
};

export const gridFrequency: GridFrequency = {
  timestamp: '2026-12-17T12:01:07+01:00',
  hz: 50.012,
  deviationMhz: 12,
  minHz: 49.981,
  maxHz: 50.024,
  ageSeconds: 150,
  scale: { minHz: 49.8, maxHz: 50.2, normalMhz: 20, fullReserveMhz: 200 },
  attribution: 'Netzfrequenz: Energy-Charts / Fraunhofer ISE (CC BY 4.0)',
};

export const comparison: Comparison = {
  // Reihenfolge der Config, nicht nach Wert sortiert
  areas: [
    { name: 'Schwabmünchen', own: true, district: false, kwp: 30_512.4, units: 1630, population: 15_512, kwpPerCapita: 1.97 },
    { name: 'Bobingen', own: false, district: false, kwp: 28_210, units: 1712, population: 18_108, kwpPerCapita: 1.56 },
    { name: 'Königsbrunn', own: false, district: false, kwp: 27_290.1, units: 2104, population: 27_847, kwpPerCapita: 0.98 },
    { name: 'Landkreis Augsburg', own: false, district: true, kwp: 561_001.5, units: 30_412, population: 263_381, kwpPerCapita: 2.13 },
  ],
  populationDate: '2025-12-31',
  populationSource: 'Bayerisches Landesamt für Statistik',
  importedAt: '2026-12-17T04:12:00+01:00',
};

export const chargingUsage: ChargingUsage = {
  ready: true,
  readyFrom: null,
  from: '2026-12-21',
  to: '2027-01-20',
  days: 31,
  minDays: 14,
  groups: {
    fast: {
      occupancy: 0.18,
      availability: 0.97,
      hours: [0.02, 0.01, 0.01, null, 0.01, 0.03, 0.08, 0.14, 0.2, 0.22, 0.24, 0.27, 0.3, 0.28, 0.26, 0.29, 0.35, 0.41, 0.38, 0.3, 0.2, 0.12, 0.06, 0.03],
    },
    normal: {
      occupancy: 0.09,
      availability: 0.99,
      hours: [0.03, 0.03, 0.03, 0.03, 0.03, 0.04, 0.06, 0.1, 0.14, 0.15, 0.14, 0.13, 0.12, 0.12, 0.11, 0.11, 0.12, 0.13, 0.12, 0.1, 0.08, 0.06, 0.04, 0.03],
    },
  },
  stations: { '900002': { occupancy: 0.21, availability: 0.98, busiestHour: 17 } },
};

export const accuracy: Accuracy = {
  windowDays: 30,
  days: [
    { date: '2026-12-13', modelKwh: 2000, satelliteKwh: 1000, deviation: 1 },
    { date: '2026-12-14', modelKwh: 2700, satelliteKwh: 3000, deviation: -0.1 },
    { date: '2026-12-15', modelKwh: 0, satelliteKwh: 0, deviation: null },
  ],
  summary: { from: '2026-12-13', to: '2026-12-15', days: 3, modelKwh: 4700, satelliteKwh: 4000, bias: 0.175, meanAbsoluteDeviation: 0.325, overestimatedDays: 1 },
};

export const months: Months = {
  months: [
    { month: '2026-12', days: 16, daysInMonth: 31, complete: false, energyKwh: 148_210 },
    { month: '2026-11', days: 30, daysInMonth: 30, complete: true, energyKwh: 612_340.5 },
  ],
};

export const monthReport: MonthReport = {
  month: '2026-11',
  days: 30,
  daysInMonth: 30,
  complete: true,
  energyKwh: 612_340.5,
  previous: null,
  next: '2026-12',
  bestDay: { day: '2026-11-04', energyKwh: 41_250 },
  peak: { kw: 9840.5, at: '2026-11-04T12:30:00+01:00' },
  lastYear: { month: '2025-11', energyKwh: 548_900, source: 'Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur' },
  buildout: { addedUnits: 9, addedKwp: 88.4, addedBalconyUnits: 4, addedStorageUnits: 7, addedStorageKwh: 71.2, minGroup: 3 },
  market: {
    days: 30,
    valueEur: 52_310.75,
    energyKwh: 612_340.5,
    negativeHours: 6.5,
    negativeEnergyKwh: 18_400,
    attribution: 'Börsenstrompreise: Bundesnetzagentur | SMARD.de (CC BY 4.0) via Energy-Charts',
  },
  co2: { tonnes: 233.3, factorYear: 2024 },
};

/** Laufender Monat: noch nicht vollständig, wenig Zubau, kein Markt und kein CO₂-Faktor */
export const runningMonthReport: MonthReport = {
  ...monthReport,
  month: '2026-12',
  days: 16,
  daysInMonth: 31,
  complete: false,
  energyKwh: 148_210,
  previous: '2026-11',
  next: null,
  peak: null,
  lastYear: { month: '2025-12', energyKwh: 301_000, source: 'Open-Meteo Archiv, Schätzung ohne Satellitenkorrektur' },
  buildout: { addedUnits: 1, addedKwp: null, addedBalconyUnits: 0, addedStorageUnits: 2, addedStorageKwh: null, minGroup: 3 },
  market: null,
  co2: null,
};

export const storageDetails: StorageDetails = {
  units: 908,
  capacityKwh: 8650.4,
  powerKw: 5120,
  medianKwh: 9.5,
  kwhPerKwp: 0.21,
  linkedShare: 0.5363,
  minGroup: 3,
  currentYear: 2026,
  years: [
    { year: 2021, added: 1, medianKwh: null, addedPvUnits: 0, perHundredPvUnits: null },
    { year: 2022, added: 66, medianKwh: 8.9, addedPvUnits: 118, perHundredPvUnits: 55.9 },
    { year: 2023, added: 218, medianKwh: 9.4, addedPvUnits: 301, perHundredPvUnits: 72.4 },
    { year: 2024, added: 180, medianKwh: 9.8, addedPvUnits: 236, perHundredPvUnits: 76.3 },
    { year: 2025, added: 141, medianKwh: 10.2, addedPvUnits: 190, perHundredPvUnits: 74.2 },
    { year: 2026, added: 163, medianKwh: 10.8, addedPvUnits: 205, perHundredPvUnits: 79.5 },
  ],
};

export const eegExpiry: EegExpiry = {
  fundingYears: 20,
  startYear: 2000,
  currentYear: 2026,
  totalKwp: 24_800,
  totalUnits: 1630,
  years: [
    { year: 2024, kwp: 268, units: 14 },
    { year: 2025, kwp: 418, units: 31 },
    { year: 2026, kwp: 329, units: 22 },
    { year: 2027, kwp: 1046, units: 58 },
    { year: 2028, kwp: 689, units: 47 },
    { year: 2029, kwp: 1349, units: 90 },
    { year: 2030, kwp: 1896, units: 104 },
    { year: 2031, kwp: 1987, units: 120 },
  ],
  expired: { kwp: 686, units: 45 },
  outlook: { untilYear: 2030, kwp: 5309, units: 321 },
};

/** Viertelstundenwerte 05:00–21:30: Süd als Sinusbogen mit Spitze 1, die Mischung flacher und breiter */
export const orientation: OrientationData = {
  totalKwp: 25_137.5,
  groups: [
    { key: 'south', kwp: 14_780.9, units: 1100, share: 0.588 },
    { key: 'southEastWest', kwp: 3091.9, units: 310, share: 0.123 },
    { key: 'eastWest', kwp: 6158.7, units: 520, share: 0.245 },
    { key: 'other', kwp: 502.7, units: 60, share: 0.02 },
    { key: 'unknown', kwp: 603.3, units: 55, share: 0.024 },
  ],
  profile: {
    date: '2026-06-21',
    southTilt: 30,
    points: Array.from({ length: 67 }, (_, index) => {
      const minutes = 5 * 60 + index * 15;
      const phase = Math.sin((Math.PI * index) / 66);
      return {
        time: `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`,
        fleet: Math.round(0.92 * Math.sqrt(phase) * 1e4) / 1e4,
        south: Math.round(phase * 1e4) / 1e4,
      };
    }),
    fleet: { peak: 0.92, peakTime: '13:15', halfPeakHours: 13.75 },
    south: { peak: 1, peakTime: '13:15', halfPeakHours: 11.25 },
    energyRatio: 1.03,
  },
};

export const API: Record<string, unknown> = {
  '/api/eeg-expiry': eegExpiry,
  '/api/storage': storageDetails,
  '/api/orientation': orientation,
  '/api/accuracy': accuracy,
  '/api/comparison': comparison,
  '/api/grid/prices': gridPrices,
  '/api/grid/mix': gridMix,
  '/api/grid/frequency': gridFrequency,
  '/api/plants': plants,
  '/api/mix': cityMix,
  '/api/now': now,
  '/api/openapi.json': openApi,
  '/api/heat-pump': heatPump,
  '/api/hydro': hydro,
  '/api/review': reviewYears,
  '/api/months': months,
  '/api/months/2026-11': monthReport,
  '/api/months/2026-12': runningMonthReport,
  '/api/review/2025': review,
  '/api/review/2024': { ...review, year: 2024, previousYear: null, co2: null, evShare: null },
  '/api/balcony': balcony,
  '/api/status': status,
  '/api/records': records,
  '/api/ev-share': evShare,
  '/api/scenario': scenario,
  '/api/municipal': municipal,
  '/api/market': market,
  '/api/best-times': bestTimes,
  '/api/charging-stations': chargingStations,
  '/api/charging-usage': chargingUsage,
  '/api/summary': summary,
  '/api/solar-share': solarShare,
  '/api/generation': generation,
  '/api/grid/forecast': gridForecast,
  '/api/buildout': buildout,
  '/api/segments': segments,
  '/api/meta': meta,
};

/** fetch-Mock, der die Fixtures nach URL ausliefert; failing-URLs antworten mit 500 */
export function mockApi(overrides: Record<string, unknown> = {}, failing: string[] = []): ReturnType<typeof vi.fn> {
  const routes = { ...API, ...overrides };
  const fetchMock = vi.fn((input: RequestInfo | URL) => {
    const url = typeof input === 'string' ? input : input instanceof URL ? input.pathname : input.url;
    const path = url.split('?')[0] ?? url;
    if (failing.includes(path) || !(path in routes)) {
      return Promise.resolve(new Response('{}', { status: 500 }));
    }
    return Promise.resolve(new Response(JSON.stringify(routes[path]), { status: 200, headers: { 'Content-Type': 'application/json' } }));
  });
  vi.stubGlobal('fetch', fetchMock);
  return fetchMock;
}
