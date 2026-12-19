<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\ImportRun;
use App\Enum\ImportStatus;
use App\Enum\ImportType;
use App\Import\UnitChanges;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class ImportRunTest extends TestCase
{
    public function testLifecycle(): void
    {
        $run = new ImportRun(ImportType::Mastr, new DateTimeImmutable('2026-12-13 03:00'));
        static::assertSame(ImportStatus::Running, $run->status);

        $run->succeed(42, new DateTimeImmutable('2026-12-13 03:01'), 'ok');
        static::assertSame(ImportStatus::Success, $run->status);
        static::assertSame(42, $run->rowCount);

        $run->fail(str_repeat('x', 3000), new DateTimeImmutable('2026-12-13 03:02'));
        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertSame(2000, mb_strlen((string) $run->message));
    }

    private static function changes(): UnitChanges
    {
        return new UnitChanges(
            new DateTimeImmutable('2026-12-10T03:00:00+00:00'),
            2,
            20.6,
            1,
            0.6,
            1,
            6.2,
            1,
            5.0,
            1,
            9.6,
        );
    }

    public function testChangesAreStoredOnSuccess(): void
    {
        $run = new ImportRun(ImportType::Mastr, new DateTimeImmutable('2026-12-17 03:00'));
        static::assertNull($run->changes());

        $run->succeed(10, new DateTimeImmutable('2026-12-17 03:01'), 'ok', self::changes());

        static::assertEquals(self::changes(), $run->changes());
    }

    public function testSucceedWithoutChangesKeepsNull(): void
    {
        $run = new ImportRun(ImportType::Mastr, new DateTimeImmutable('2026-12-17 03:00'));
        $run->succeed(10, new DateTimeImmutable('2026-12-17 03:01'));

        static::assertNull($run->changes());
    }

    public function testBrokenStoredChangesReadAsNull(): void
    {
        $run = new ImportRun(ImportType::Mastr, new DateTimeImmutable('2026-12-17 03:00'));
        new ReflectionProperty(ImportRun::class, 'changes')->setValue($run, ['pvAdded' => 'kaputt']);

        static::assertNull($run->changes());
    }
}
