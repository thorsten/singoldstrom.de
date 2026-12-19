import { describe, expect, it } from 'vitest';
import { plants } from '../../test/fixtures';
import { plantBounds } from './plantLayers';

describe('plantBounds', () => {
  it('spans all plants and charging stations', () => {
    expect(
      plantBounds(plants.features, [
        { geometry: { coordinates: [10.70, 48.20] } },
        { geometry: { coordinates: [10.79, 48.15] } },
      ]),
    ).toEqual([
      [48.15, 10.7],
      [48.2, 10.79],
    ]);
  });

  it('includes the hydropower plant and the storage north-west of the centre', () => {
    const bounds = plantBounds(plants.features, []);
    expect(bounds).not.toBeNull();
    const [[south, west], [north, east]] = bounds ?? [[0, 0], [0, 0]];
    for (const plant of plants.features) {
      const [lon, lat] = plant.geometry.coordinates;
      expect(lat).toBeGreaterThanOrEqual(south);
      expect(lat).toBeLessThanOrEqual(north);
      expect(lon).toBeGreaterThanOrEqual(west);
      expect(lon).toBeLessThanOrEqual(east);
    }
  });

  it('has no bounds without points', () => {
    expect(plantBounds([], [])).toBeNull();
  });
});
