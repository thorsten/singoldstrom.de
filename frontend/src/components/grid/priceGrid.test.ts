import { describe, expect, it } from 'vitest';
import { gridPrices, gridPricesWithTomorrow } from '../../test/fixtures';
import { columnCenter, dayName, isWeekend, localNow, nowSlot, rowLabel, sharePercent, shortDate, slotTime, startsWeek, sunColumns, weekdayShort } from './priceGrid';

const [tomorrow, today, yesterday] = gridPricesWithTomorrow.days;

describe('labels', () => {
  it('shortens dates and weekdays', () => {
    expect(shortDate('2026-12-17')).toBe('17.12.');
    expect(weekdayShort(1)).toBe('Mo');
    expect(weekdayShort(7)).toBe('So');
    expect(weekdayShort(8)).toBe('');
  });

  it('names tomorrow and today in words, other days by weekday and date', () => {
    expect(rowLabel(tomorrow!)).toBe('Morgen');
    expect(rowLabel(today!)).toBe('Heute');
    expect(rowLabel(yesterday!)).toBe('Mi 16.12.');
    expect(dayName(tomorrow!)).toBe('Morgen, Fr., 18.12.');
    expect(dayName(today!)).toBe('Heute, Do., 17.12.');
    expect(dayName(yesterday!)).toBe('Mi., 16.12.');
  });

  it('knows Saturday and Sunday as the weekend', () => {
    expect([1, 2, 3, 4, 5, 6, 7].filter(isWeekend)).toEqual([6, 7]);
  });

  it('formats the start of a quarter hour', () => {
    expect(slotTime(0)).toBe('00:00');
    expect(slotTime(53)).toBe('13:15');
    expect(slotTime(95)).toBe('23:45');
  });
});

describe('startsWeek', () => {
  it('puts the gap above every Sunday except in the first row', () => {
    const days = gridPricesWithTomorrow.days;
    // Fr 18. (morgen), Do 17., Mi 16., Di 15., Mo 14., So 13., Sa 12.
    expect(days.map((_, index) => startsWeek(days, index))).toEqual([false, false, false, false, false, true, false]);
    expect(startsWeek([days[5]!], 0)).toBe(false);
  });
});

describe('localNow', () => {
  it('gives date and quarter hour in Berlin time', () => {
    expect(localNow(new Date('2026-12-17T12:20:00Z'))).toEqual({ date: '2026-12-17', slot: 53 }); // 13:20 MEZ
    expect(localNow(new Date('2026-12-17T23:05:00Z'))).toEqual({ date: '2026-12-18', slot: 0 });
    expect(localNow(new Date('2026-07-01T21:59:00Z'))).toEqual({ date: '2026-07-01', slot: 95 }); // 23:59 MESZ
  });

  it('marks the slot only in the row of today', () => {
    const now = { date: '2026-12-17', slot: 53 };
    expect(nowSlot(today!, now)).toBe(53);
    expect(nowSlot(yesterday!, now)).toBeNull();
    expect(nowSlot(tomorrow!, now)).toBeNull();
    // Die Antwort ist bis zu 15 Minuten alt: nach Mitternacht ist „heute“ der API schon gestern
    expect(nowSlot(gridPrices.days[0]!, { date: '2026-12-18', slot: 0 })).toBeNull();
  });
});

describe('columnCenter', () => {
  it('gives the middle of a column in percent', () => {
    expect(columnCenter(0, 96)).toBeCloseTo(0.52, 2);
    expect(columnCenter(48, 96)).toBeCloseTo(50.52, 2);
    expect(columnCenter(12, 24)).toBeCloseTo(52.08, 2);
  });
});

describe('sun marks', () => {
  it('names the threshold as a percentage', () => {
    expect(sharePercent(0.5)).toBe('50 %');
    expect(sharePercent(0.6)).toBe('60 %');
  });

  it('marks the columns of the day unless switched off', () => {
    expect([...sunColumns(today!, true)]).toEqual([47, 48, 49, 50, 51, 52, 53]);
    expect(sunColumns(today!, false).size).toBe(0);
    expect(sunColumns(yesterday!, true).size).toBe(0);
  });
});
