<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Import\MastrImporter;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class PlantsListCommandTest extends KernelTestCase
{
    public function testListsEveryPointWithTypeCapacityAndOperator(): void
    {
        $kernel = static::bootKernel();
        /** @var array<string, mixed> $payload */
        $payload = json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/mastr/mastr-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);
        $importer->import($payload);

        $tester = new CommandTester(new Application($kernel)->find('app:plants:list'));
        $tester->execute([]);
        $output = $tester->getDisplay();

        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('PV-Freifläche', $output);
        static::assertStringContainsString('749,5 kW', $output);
        static::assertStringContainsString('Stadt Musterstadt', $output);
        static::assertStringContainsString('Wasserkraft', $output);
        static::assertStringContainsString('SEE900000000201', $output);
        static::assertStringContainsString('2 Anlagen einzeln', $output);
        static::assertStringContainsString('Aggregat Stadtgebiet: PV 4 Anlagen', $output);
        // Plants not shown never appear by number
        static::assertStringNotContainsString('SEE900000000001', $output);
    }

    public function testMarksPrivateOperators(): void
    {
        $kernel = static::bootKernel();
        /** @var array<string, mixed> $payload */
        $payload = json_decode(
            (string) file_get_contents(__DIR__ . '/../../Fixtures/mastr/mastr-schwabmuenchen.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        static::assertIsArray($payload['hydroUnits']);
        static::assertIsArray($payload['hydroUnits'][0]);
        $payload['hydroUnits'][0]['operatorOrganisation'] = false;
        $importer = static::getContainer()->get(MastrImporter::class);
        static::assertInstanceOf(MastrImporter::class, $importer);
        $importer->import($payload);

        $tester = new CommandTester(new Application($kernel)->find('app:plants:list'));
        $tester->execute([]);

        static::assertStringContainsString('privat', $tester->getDisplay());
    }
}
