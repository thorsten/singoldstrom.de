<?php

declare(strict_types=1);

namespace App\Tests\Unit\Scenario;

use App\Scenario\ReferenceYear;
use Override;
use PHPUnit\Framework\TestCase;

final class ReferenceYearTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'ref');
    }

    #[Override]
    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testLoadsTheFileAndSumsTheSpecificYield(): void
    {
        file_put_contents($this->file, json_encode([
            'year' => 2025,
            'pvPerKwp' => [0.0, 0.5, 0.25],
            'consumptionKw' => [1, 2.0, 3.0],
        ]));
        $reference = new ReferenceYear($this->file);

        static::assertSame(
            ['year' => 2025, 'pvPerKwp' => [0.0, 0.5, 0.25], 'consumptionKw' => [1.0, 2.0, 3.0], 'windPerKw' => null],
            $reference->load(),
        );
        static::assertSame(0.75, $reference->specificYield());
    }

    public function testLoadsTheWindSeries(): void
    {
        file_put_contents($this->file, json_encode([
            'year' => 2025,
            'pvPerKwp' => [0.0, 0.5, 0.25],
            'consumptionKw' => [1, 2.0, 3.0],
            'windPerKw' => [0.85, 0, 0.2],
        ]));

        static::assertSame([0.85, 0.0, 0.2], new ReferenceYear($this->file)->load()['windPerKw'] ?? null);
    }

    public function testABrokenWindSeriesLeavesSunAndConsumptionUsable(): void
    {
        foreach ([
            '[0.1, 0.2]',
            '[0.1, "x", 0.3]',
            '"windy"',
            'null',
        ] as $wind) {
            file_put_contents(
                $this->file,
                sprintf(
                    '{"year": 2025, "pvPerKwp": [0.0, 0.5, 0.25], "consumptionKw": [1.0, 2.0, 3.0], "windPerKw": %s}',
                    $wind,
                ),
            );
            $data = new ReferenceYear($this->file)->load();

            static::assertNotNull($data, $wind);
            static::assertNull($data['windPerKw'], $wind);
            static::assertSame([0.0, 0.5, 0.25], $data['pvPerKwp'], $wind);
        }
    }

    public function testMissingFileYieldsNull(): void
    {
        $reference = new ReferenceYear('/nonexistent/reference.json');

        static::assertNull($reference->load());
        static::assertNull($reference->specificYield());
    }

    public function testIncompleteOrInconsistentFilesYieldNull(): void
    {
        foreach ([
            '{"year": 2025}',
            'not json',
            '{"year": 2025, "pvPerKwp": [0.1, 0.2], "consumptionKw": [1.0]}',
            '{"year": "2025", "pvPerKwp": [0.1], "consumptionKw": [1.0]}',
            '{"year": 2025, "pvPerKwp": [0.1, "x"], "consumptionKw": [1.0, 2.0]}',
        ] as $content) {
            file_put_contents($this->file, $content);
            static::assertNull(new ReferenceYear($this->file)->load(), $content);
        }
    }
}
