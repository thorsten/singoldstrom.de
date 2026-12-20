<?php

declare(strict_types=1);

namespace App\Tests\Functional\Internal;

use App\Entity\ComparisonCapacity;
use App\Entity\ImportRun;
use App\Entity\PvUnit;
use App\Enum\ImportStatus;
use App\Import\MastrImporter;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The sums of the comparison "kWp per inhabitant" travel in the key "comparison" of the MaStR payload.
 */
final class MastrImportComparisonTest extends KernelTestCase
{
    private const string FIXTURE = __DIR__ . '/../../Fixtures/mastr/mastr-schwabmuenchen.json';

    private const array COMPARISON = [
        ['key' => '09772200', 'kwp' => 774.6, 'units' => 4],
        ['key' => '09772125', 'kwp' => 10.0, 'units' => 1],
        ['key' => '09772', 'kwp' => 808.1, 'units' => 8],
    ];

    private static function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    /**
     * @param array<string, mixed> $extra
     */
    private static function import(array $extra): ImportRun
    {
        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);

        return $importer->import([...$payload, ...$extra]);
    }

    /**
     * @return array<string, array{float, int}> area key => kWp and units
     */
    private static function stored(): array
    {
        self::em()->clear();
        $rows = [];
        foreach (self::em()->getRepository(ComparisonCapacity::class)->findAll() as $row) {
            $rows[$row->areaKey] = [$row->kwp, $row->units];
        }
        ksort($rows);

        return $rows;
    }

    public function testStoresTheSums(): void
    {
        static::bootKernel();

        $run = self::import(['comparison' => self::COMPARISON]);

        static::assertSame(ImportStatus::Success, $run->status);
        static::assertSame(['09772' => [808.1, 8], '09772125' => [10.0, 1], '09772200' => [774.6, 4]], self::stored());
    }

    public function testAPayloadWithoutTheKeyLeavesTheTableAlone(): void
    {
        static::bootKernel();
        self::import(['comparison' => self::COMPARISON]);

        // An older extract: the fixture file has no "comparison"
        $run = self::import([]);

        static::assertSame(ImportStatus::Success, $run->status);
        static::assertCount(3, self::stored());
    }

    public function testANewImportReplacesAllRows(): void
    {
        static::bootKernel();
        self::import(['comparison' => self::COMPARISON]);

        self::import([
            'comparison' => [
                ['key' => '09772200', 'kwp' => 800.0, 'units' => 5],
                ['key' => '09772163', 'kwp' => 3.5, 'units' => 2],
            ],
        ]);

        static::assertSame(['09772163' => [3.5, 2], '09772200' => [800.0, 5]], self::stored());
    }

    public function testAnEmptyListEmptiesTheTable(): void
    {
        static::bootKernel();
        self::import(['comparison' => self::COMPARISON]);

        self::import(['comparison' => []]);

        static::assertSame([], self::stored());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function broken(): iterable
    {
        yield 'not a list' => ['x'];
        yield 'row is not an object' => [['x']];
        yield 'key is not a string' => [[['key' => 9772200, 'kwp' => 1.0, 'units' => 1]]];
        yield 'key is empty' => [[['key' => '', 'kwp' => 1.0, 'units' => 1]]];
        yield 'key is too long for the column' => [[['key' => '097722001', 'kwp' => 1.0, 'units' => 1]]];
        yield 'kwp missing' => [[['key' => '09772200', 'units' => 1]]];
        yield 'kwp negative' => [[['key' => '09772200', 'kwp' => -1.0, 'units' => 1]]];
        yield 'kwp is a string' => [[['key' => '09772200', 'kwp' => '12', 'units' => 1]]];
        yield 'units is a float' => [[['key' => '09772200', 'kwp' => 1.0, 'units' => 1.5]]];
        yield 'units negative' => [[['key' => '09772200', 'kwp' => 1.0, 'units' => -1]]];
        yield 'key twice' => [[
            ['key' => '09772200', 'kwp' => 1.0, 'units' => 1],
            ['key' => '09772200', 'kwp' => 2.0, 'units' => 2],
        ]];
    }

    #[DataProvider('broken')]
    public function testABrokenComparisonRejectsTheWholeImport(mixed $comparison): void
    {
        static::bootKernel();

        $run = self::import(['comparison' => $comparison]);

        static::assertSame(ImportStatus::Failed, $run->status);
        static::assertStringContainsString('comparison', (string) $run->message);
        static::assertSame(0, self::em()->getRepository(PvUnit::class)->count());
        static::assertSame([], self::stored());
    }

    public function testAnIntegerCapacityIsAccepted(): void
    {
        static::bootKernel();

        // JSON has no float type: 10.0 may arrive as 10
        self::import(['comparison' => [['key' => '09772125', 'kwp' => 10, 'units' => 1]]]);

        static::assertSame(['09772125' => [10.0, 1]], self::stored());
    }
}
