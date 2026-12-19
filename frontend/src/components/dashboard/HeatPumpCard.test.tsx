import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { HeatPumpDay } from '../../api/types';
import { heatPump } from '../../test/fixtures';
import { HeatPumpCard, isHeatingSeason } from './HeatPumpCard';

const today = heatPump.today as HeatPumpDay;

describe('HeatPumpCard', () => {
  it('shows today and tomorrow with both flow temperatures and the month so far', () => {
    render(<HeatPumpCard data={heatPump} />);

    expect(screen.getByRole('heading', { name: 'Wärmepumpen-Wetter' })).toBeInTheDocument();
    const todayGroup = screen.getByRole('group', { name: 'Heute' });
    expect(within(todayGroup).getByText('1,8 °C')).toBeInTheDocument();
    expect(within(todayGroup).getByText('4,2')).toBeInTheDocument();
    expect(within(todayGroup).getByText('2,8')).toBeInTheDocument();
    expect(within(todayGroup).getByText(/−2,1 bis 5,0 °C|-2,1 bis 5,0 °C/)).toBeInTheDocument();
    expect(within(screen.getByRole('group', { name: 'Morgen' })).getByText('4,4')).toBeInTheDocument();
    expect(screen.getByText('Dezember bisher: 290 Gradtage, 8 % mehr als im Vorjahr')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Richtwert' })).toHaveAttribute('href', '/ueber#waermepumpen');
  });

  it('says there is hardly any heat demand on warm days', () => {
    const warm = { ...today, copFloor: null, copRadiator: null, degreeDays: 0 };
    render(<HeatPumpCard data={{ ...heatPump, today: warm, tomorrow: null, monthToDate: null }} />);

    expect(within(screen.getByRole('group', { name: 'Heute' })).getByText('kaum Heizbedarf')).toBeInTheDocument();
    expect(screen.queryByRole('group', { name: 'Morgen' })).not.toBeInTheDocument();
    expect(screen.queryByText(/bisher/)).not.toBeInTheDocument();
  });

  it('leaves out the comparison without last year and says less when colder last year', () => {
    const month = heatPump.monthToDate as NonNullable<typeof heatPump.monthToDate>;
    const { unmount } = render(<HeatPumpCard data={{ ...heatPump, monthToDate: { ...month, previousYear: null, changePercent: null } }} />);
    expect(screen.getByText('Dezember bisher: 290 Gradtage')).toBeInTheDocument();
    unmount();
    render(<HeatPumpCard data={{ ...heatPump, monthToDate: { ...month, changePercent: -12.3 } }} />);
    expect(screen.getByText('Dezember bisher: 290 Gradtage, 12 % weniger als im Vorjahr')).toBeInTheDocument();
  });

  it('shows only tomorrow when today is missing', () => {
    render(<HeatPumpCard data={{ ...heatPump, today: null }} />);
    expect(screen.queryByRole('group', { name: 'Heute' })).not.toBeInTheDocument();
    expect(screen.getByRole('group', { name: 'Morgen' })).toBeInTheDocument();
  });

  it('renders nothing without today and tomorrow', () => {
    const { container } = render(<HeatPumpCard data={{ ...heatPump, today: null, tomorrow: null }} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('knows the heating season in Berlin', () => {
    expect(isHeatingSeason(new Date('2026-10-01T10:00:00Z'))).toBe(true);
    expect(isHeatingSeason(new Date('2026-03-31T10:00:00Z'))).toBe(true);
    expect(isHeatingSeason(new Date('2026-04-01T10:00:00Z'))).toBe(false);
    expect(isHeatingSeason(new Date('2026-09-30T21:30:00Z'))).toBe(false);
    expect(isHeatingSeason(new Date('2026-09-30T22:30:00Z'))).toBe(true);
  });
});
