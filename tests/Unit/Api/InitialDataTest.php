<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\InitialData;
use App\Api\MetaDocument;
use App\Api\SummaryProvider;
use App\Grid\SolarShareProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

final class InitialDataTest extends TestCase
{
    public function testFailureYieldsNoDataAndIsLogged(): void
    {
        // Providers without their dependencies fail on first use, like a provider without a database
        $summary = new ReflectionClass(SummaryProvider::class)->newInstanceWithoutConstructor();
        $solarShare = new ReflectionClass(SolarShareProvider::class)->newInstanceWithoutConstructor();
        $meta = new ReflectionClass(MetaDocument::class)->newInstanceWithoutConstructor();
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        static::assertNull(new InitialData($summary, $solarShare, $meta, $logger)->home());
    }
}
