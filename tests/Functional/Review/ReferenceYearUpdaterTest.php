<?php

declare(strict_types=1);

namespace App\Tests\Functional\Review;

use App\Enum\ImportStatus;
use App\Review\ReferenceYearFiles;
use App\Review\ReferenceYearUpdater;
use App\Scenario\ArchiveIrradianceClient;
use App\Tests\Functional\EstimationTestCase;
use App\Tests\Functional\Scenario\ReferenceYearBuilderTest;
use Override;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ReferenceYearUpdaterTest extends EstimationTestCase
{
    #[Override]
    protected function tearDown(): void
    {
        $directory = static::getContainer()->getParameter('app.review.generated_directory');
        static::assertIsString($directory);
        $files = glob($directory . '/reference-*.json');
        array_map(unlink(...), false === $files ? [] : $files);
        parent::tearDown();
    }

    private static function updater(): ReferenceYearUpdater
    {
        $updater = static::getContainer()->get(ReferenceYearUpdater::class);
        static::assertInstanceOf(ReferenceYearUpdater::class, $updater);

        return $updater;
    }

    private static function files(): ReferenceYearFiles
    {
        $files = static::getContainer()->get(ReferenceYearFiles::class);
        static::assertInstanceOf(ReferenceYearFiles::class, $files);

        return $files;
    }

    public function testNotDueBeforeTheEighthOfJanuary(): void
    {
        foreach (['2026-12-17 11:00:00 UTC', '2027-01-07 12:00:00 UTC', '2027-02-10 12:00:00 UTC'] as $now) {
            static::mockTime($now);
            static::bootKernel();
            static::assertNull(self::updater()->updateIfDue(), $now);
            static::ensureKernelShutdown();
        }
    }

    public function testBuildsLastYearOnceFromTheEighthOfJanuary(): void
    {
        static::mockTime('2027-01-08 10:00:00 UTC');
        static::bootKernel();
        self::importMastrFixture();
        ReferenceYearBuilderTest::mockArchive(500.0);

        $run = self::updater()->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertContains(2026, self::files()->years());
        static::assertCount(8760, self::files()->pvPerKwp(2026) ?? []);
        // The file exists now: nothing more to do
        static::assertNull(self::updater()->updateIfDue());
    }

    public function testFailedBuildIsRetriedAfterAnHour(): void
    {
        static::mockTime('2027-01-08 10:00:00 UTC');
        static::bootKernel();
        self::importMastrFixture();
        static::getContainer()->set(
            ArchiveIrradianceClient::class,
            new ArchiveIrradianceClient(new MockHttpClient(new MockResponse('', [
                'http_code' => 503,
            ])), 48.1789, 10.7578),
        );

        $run = self::updater()->updateIfDue();
        static::assertNotNull($run);
        static::assertSame(ImportStatus::Failed, $run->status);

        static::mockTime('2027-01-08 10:30:00 UTC');
        static::assertNull(self::updater()->updateIfDue());
        static::mockTime('2027-01-08 11:01:00 UTC');
        static::assertNotNull(self::updater()->updateIfDue());
    }
}
