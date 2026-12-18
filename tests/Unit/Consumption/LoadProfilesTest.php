<?php

declare(strict_types=1);

namespace App\Tests\Unit\Consumption;

use App\Consumption\DayType;
use App\Consumption\LoadProfiles;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LoadProfilesTest extends TestCase
{
    private const string FILE = __DIR__ . '/../../../config/load-profiles/bdew-2025.json';

    public function testCommittedFileIsComplete(): void
    {
        $profiles = new LoadProfiles(self::FILE);

        foreach (['H25', 'G25'] as $profile) {
            for ($month = 1; $month <= 12; ++$month) {
                foreach (DayType::cases() as $type) {
                    for ($slot = 0; $slot < 96; ++$slot) {
                        static::assertGreaterThan(0.0, $profiles->value($profile, $month, $type, $slot));
                    }
                }
            }
        }
        static::assertSame(22.152, $profiles->value('H25', 1, DayType::Saturday, 0));
    }

    public function testUnknownProfileFails(): void
    {
        $this->expectException(RuntimeException::class);
        new LoadProfiles(self::FILE)->value('L25', 1, DayType::Workday, 0);
    }

    public function testMissingFileFails(): void
    {
        $profiles = new LoadProfiles(self::FILE . '.missing'); // lazy: no error yet

        $this->expectException(RuntimeException::class);
        $profiles->value('H25', 1, DayType::Workday, 0);
    }
}
