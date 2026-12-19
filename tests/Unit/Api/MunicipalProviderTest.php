<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api;

use App\Api\MunicipalProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MunicipalProviderTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function names(): iterable
    {
        yield 'meaningful' => [' PV Grundschule ', 'PV Grundschule'];
        yield 'missing' => [null, null];
        yield 'blank' => ['   ', null];
        yield 'digits only' => ['12345', null];
        yield 'unit number' => ['SEE912345678901', null];
        yield 'own number' => ['SEE900000000003', null];
    }

    #[DataProvider('names')]
    public function testDisplayName(?string $name, ?string $expected): void
    {
        static::assertSame($expected, MunicipalProvider::displayName($name, 'SEE900000000003'));
    }
}
