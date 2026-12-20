<?php

declare(strict_types=1);

namespace App\Tests\Functional\Hydro;

use App\Repository\RiverFlowRepository;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RiverFlowRepositoryTest extends KernelTestCase
{
    private static function repository(): RiverFlowRepository
    {
        static::bootKernel();
        $repository = static::getContainer()->get(RiverFlowRepository::class);
        static::assertInstanceOf(RiverFlowRepository::class, $repository);

        return $repository;
    }

    public function testUpsertOverwritesAndKeepsGaugesApart(): void
    {
        $repository = self::repository();
        $t0 = new DateTimeImmutable('2026-12-17 10:00 UTC')->getTimestamp();

        static::assertNull($repository->latest('tuerkheim'));
        static::assertSame(0, $repository->upsert('tuerkheim', []));
        static::assertSame(2, $repository->upsert('tuerkheim', [$t0 => 8.0, $t0 + 900 => 8.5]));
        static::assertSame(1, $repository->upsert('langerringen', [$t0 => 0.9]));
        // Raw values are corrected later: the same instant again overwrites instead of violating the unique key
        static::assertSame(2, $repository->upsert('tuerkheim', [$t0 + 900 => 9.0, $t0 + 1800 => 9.5]));

        static::assertSame(
            [$t0 => 8.0, $t0 + 900 => 9.0, $t0 + 1800 => 9.5],
            $repository->between(
                'tuerkheim',
                new DateTimeImmutable('@' . $t0),
                new DateTimeImmutable('@' . ($t0 + 2700)),
            ),
        );
        // The end is exclusive
        static::assertSame(
            [$t0 => 8.0],
            $repository->between(
                'tuerkheim',
                new DateTimeImmutable('@' . $t0),
                new DateTimeImmutable('@' . ($t0 + 900)),
            ),
        );
        $latest = $repository->latest('tuerkheim');
        static::assertNotNull($latest);
        static::assertSame($t0 + 1800, $latest['at']->getTimestamp());
        static::assertSame(9.5, $latest['flowM3s']);
        static::assertSame(0.9, $repository->latest('langerringen')['flowM3s'] ?? null);
    }

    public function testPurgeRemovesOnlyOlderRows(): void
    {
        $repository = self::repository();
        $old = new DateTimeImmutable('2025-01-01 00:00 UTC')->getTimestamp();
        $new = new DateTimeImmutable('2026-12-17 10:00 UTC')->getTimestamp();
        $repository->upsert('tuerkheim', [$old => 1.0, $new => 2.0]);

        static::assertSame(1, $repository->purgeBefore(new DateTimeImmutable('2026-01-01 00:00 UTC')));
        static::assertSame(
            [$new => 2.0],
            $repository->between(
                'tuerkheim',
                new DateTimeImmutable('2024-01-01 UTC'),
                new DateTimeImmutable('2027-01-01 UTC'),
            ),
        );
    }
}
