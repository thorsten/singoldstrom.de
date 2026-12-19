<?php

declare(strict_types=1);

namespace App\Tests\Unit\Weather;

use App\Entity\ImportRun;
use App\Enum\ImportStatus;
use App\Repository\ImportRunRepository;
use App\Repository\WeatherHourRepository;
use App\Weather\WeatherClient;
use App\Weather\WeatherUpdater;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class WeatherUpdaterTest extends TestCase
{
    public function testAnyErrorFailsTheRunInsteadOfLeavingItRunning(): void
    {
        $rows = self::createStub(WeatherHourRepository::class);
        // e.g. a DBAL exception, which is no RuntimeException
        $rows->method('upsert')->willThrowException(new LogicException('database gone'));
        $client = new WeatherClient(
            new MockHttpClient(new JsonMockResponse([
                'hourly' => ['time' => ['2026-12-17T00:00'], 'temperature_2m' => [1.0]],
            ])),
            48.18,
            10.76,
        );
        $dispatched = [];
        $dispatcher = self::createStub(EventDispatcherInterface::class);
        $dispatcher
            ->method('dispatch')
            ->willReturnCallback(static function (object $event) use (&$dispatched): object {
                $dispatched[] = $event;

                return $event;
            });

        $run = new WeatherUpdater(
            $client,
            $rows,
            self::createStub(ImportRunRepository::class),
            $dispatcher,
            new MockClock('2026-12-17 11:00:00 UTC'),
            60,
        )->updateIfDue();

        static::assertInstanceOf(ImportRun::class, $run);
        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertSame('database gone', $run->message);
        static::assertCount(1, $dispatched);
    }
}
