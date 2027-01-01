<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The tests run with their own city (config/packages/test/city.yaml). A key that is missing there would let a value of
 * the real city leak into the tests.
 */
final class CityConfigTest extends TestCase
{
    /**
     * @return list<string>
     */
    private static function keys(string $file): array
    {
        /** @var array{parameters: array<string, mixed>} $config */
        $config = Yaml::parseFile(__DIR__ . '/../../config/packages/' . $file);
        $keys = array_keys($config['parameters']);
        sort($keys);

        return $keys;
    }

    public function testEveryCityParameterIsPinnedForTheTests(): void
    {
        static::assertSame(self::keys('city.yaml'), self::keys('test/city.yaml'));
    }
}
