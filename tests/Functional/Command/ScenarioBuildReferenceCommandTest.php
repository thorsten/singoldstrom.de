<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Tests\Functional\EstimationTestCase;
use App\Tests\Functional\Scenario\ReferenceYearBuilderTest;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ScenarioBuildReferenceCommandTest extends EstimationTestCase
{
    public function testWritesTheReferenceFile(): void
    {
        $kernel = static::bootKernel();
        self::importMastrFixture();
        ReferenceYearBuilderTest::mockArchive(500.0);
        $output = sys_get_temp_dir() . '/reference-' . uniqid() . '/reference.json';

        $tester = new CommandTester(new Application($kernel)->find('app:scenario:build-reference'));
        $tester->execute(['--year' => '2025', '--output' => $output]);

        try {
            $tester->assertCommandIsSuccessful();
            $data = json_decode((string) file_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
            static::assertSame(2025, $data['year']);
            static::assertCount(8760, $data['pvPerKwp']);
            static::assertStringContainsString('kWh/kWp', $tester->getDisplay());
            static::assertCount(8760, $data['windPerKw']);
            static::assertArrayNotHasKey('windError', $data);
            // 6 m/s all year: 8,759 hours × 0.16907
            static::assertStringContainsString('1.481 Volllaststunden', $tester->getDisplay());
        } finally {
            if (is_file($output)) {
                unlink($output);
                rmdir(dirname($output));
            }
        }
    }

    public function testWritesTheFileWithoutWindButFailsWhenTheWindRequestFails(): void
    {
        $kernel = static::bootKernel();
        self::importMastrFixture();
        ReferenceYearBuilderTest::mockArchive(500.0, wind: null);
        $output = sys_get_temp_dir() . '/reference-' . uniqid() . '/reference.json';

        $tester = new CommandTester(new Application($kernel)->find('app:scenario:build-reference'));
        $tester->execute(['--year' => '2025', '--output' => $output]);

        try {
            static::assertSame(Command::FAILURE, $tester->getStatusCode());
            static::assertStringContainsString('Wind is out today', $tester->getDisplay());
            $data = json_decode((string) file_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
            static::assertCount(8760, $data['pvPerKwp']);
            static::assertArrayNotHasKey('windPerKw', $data);
            // The reason is for the operator, not for the file
            static::assertArrayNotHasKey('windError', $data);
        } finally {
            if (is_file($output)) {
                unlink($output);
                rmdir(dirname($output));
            }
        }
    }

    public function testFailsWithoutMastrData(): void
    {
        $kernel = static::bootKernel();
        ReferenceYearBuilderTest::mockArchive(500.0);

        $tester = new CommandTester(new Application($kernel)->find('app:scenario:build-reference'));
        $tester->execute(['--year' => '2025', '--output' => sys_get_temp_dir() . '/never-written.json']);

        static::assertSame(Command::FAILURE, $tester->getStatusCode());
        static::assertStringContainsString('No orientation buckets', $tester->getDisplay());
        static::assertFileDoesNotExist(sys_get_temp_dir() . '/never-written.json');
    }
}
