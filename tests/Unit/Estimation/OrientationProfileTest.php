<?php

declare(strict_types=1);

namespace App\Tests\Unit\Estimation;

use App\Api\LocalTime;
use App\Entity\OrientationBucket;
use App\Estimation\OrientationProfile;
use App\Repository\OrientationBucketRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class OrientationProfileTest extends TestCase
{
    /**
     * @param list<OrientationBucket> $buckets
     */
    private static function profile(array $buckets, string $day = '06-21'): OrientationProfile
    {
        $repository = self::createStub(OrientationBucketRepository::class);
        $repository->method('findAll')->willReturn($buckets);

        return new OrientationProfile(
            $repository,
            new LocalTime(new MockClock('2026-12-17 11:00:00 UTC'), 'Europe/Berlin'),
            48.1789,
            10.7578,
            0,
            30,
            $day,
        );
    }

    public function testAnEastWestFleetIsWiderAndLowerThanSouth(): void
    {
        $profile = self::profile([
            new OrientationBucket(-90, 13, 1.0, 50.0, 10),
            new OrientationBucket(90, 13, 1.0, 50.0, 10),
        ])->profile();

        static::assertNotNull($profile);
        static::assertSame('2026-06-21', $profile['date']);
        static::assertSame(1.0, $profile['south']['peak']);
        static::assertLessThan(1.0, $profile['fleet']['peak']);
        static::assertGreaterThan($profile['south']['halfPeakHours'], $profile['fleet']['halfPeakHours']);
        // Flat east-west modules give up a little yield on a summer day
        static::assertGreaterThan(0.85, $profile['energyRatio']);
        static::assertLessThan(1.05, $profile['energyRatio']);
        // Points are a quarter hour apart, in local time, and both curves start near zero
        static::assertSame($profile['points'][0]['time'], min(array_column($profile['points'], 'time')));
        static::assertLessThan(0.1, $profile['points'][0]['south']);
    }

    public function testAllSouthAtTheReferenceTiltEqualsTheReference(): void
    {
        $profile = self::profile([new OrientationBucket(0, 30, 1.0, 100.0, 20)])->profile();

        static::assertNotNull($profile);
        static::assertSame($profile['south'], $profile['fleet']);
        static::assertSame(1.0, $profile['energyRatio']);
    }

    public function testTheYieldFactorRaisesTheCurve(): void
    {
        $profile = self::profile([new OrientationBucket(0, 30, 1.2, 100.0, 1)])->profile();

        static::assertNotNull($profile);
        static::assertEqualsWithDelta(1.2, $profile['fleet']['peak'], 0.0001);
        static::assertSame($profile['south']['peakTime'], $profile['fleet']['peakTime']);
    }

    public function testNoProfileWithoutCapacity(): void
    {
        static::assertNull(self::profile([])->profile());
        static::assertNull(self::profile([new OrientationBucket(0, 30, 1.0, 0.0, 0)])->profile());
    }

    public function testTheReferenceDayComesFromTheConfig(): void
    {
        // A north wall on the shortest day: diffuse light only, far below the south peak
        $profile = self::profile([new OrientationBucket(180, 90, 1.0, 10.0, 1)], '12-21')->profile();

        static::assertNotNull($profile);
        static::assertSame('2026-12-21', $profile['date']);
        static::assertLessThan(0.2, $profile['fleet']['peak']);
    }
}
