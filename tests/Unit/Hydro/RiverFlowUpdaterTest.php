<?php

declare(strict_types=1);

namespace App\Tests\Unit\Hydro;

use App\Enum\ImportStatus;
use App\Hydro\HndClient;
use App\Hydro\HydroConfig;
use App\Hydro\RiverFlowUpdater;
use App\Repository\ImportRunRepository;
use App\Repository\RiverFlowRepository;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class RiverFlowUpdaterTest extends TestCase
{
    public function testADatabaseErrorFailsTheRunInsteadOfLeavingItRunning(): void
    {
        $rows = self::createStub(RiverFlowRepository::class);
        $rows->method('upsert')->willThrowException(new LogicException('database gone'));
        $html = '<table  class="tblsort"><thead><tr><th>Datum</th><th>Abfluss m³/s</th></tr></thead><tbody><tr><td >17.12.2026 11:45</td><td >5,0</td></tr></tbody></table>';
        $dispatched = [];
        $dispatcher = self::createStub(EventDispatcherInterface::class);
        $dispatcher
            ->method('dispatch')
            ->willReturnCallback(static function (object $event) use (&$dispatched): object {
                $dispatched[] = $event;

                return $event;
            });

        $run = new RiverFlowUpdater(
            new HndClient(new MockHttpClient(new MockResponse($html)), 'Europe/Berlin'),
            $rows,
            new HydroConfig(
                ['tuerkheim' => ['name' => 'T', 'river' => 'W', 'url' => 'https://hnd.test/t', 'design_flow' => 10.0]],
                [],
                4132,
                'Quelle',
                10,
                180,
                'CC BY 4.0',
            ),
            self::createStub(ImportRunRepository::class),
            $dispatcher,
            new MockClock('2026-12-17 11:00:00 UTC'),
            60,
            400,
        )->updateIfDue();

        static::assertNotNull($run);
        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('database gone', (string) $run->message);
        static::assertCount(1, $dispatched);
    }
}
