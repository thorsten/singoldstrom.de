<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class MastrOperatorsCommandTest extends KernelTestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mastr';

    private function tester(): CommandTester
    {
        return new CommandTester(new Application(static::bootKernel())->find('app:mastr:operators'));
    }

    public function testListsOrganisationsWithTheirUnitsInTheMunicipality(): void
    {
        $tester = $this->tester();
        $tester->execute(['source' => self::FIXTURES]);
        $output = $tester->getDisplay();

        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('ABR900000000777', $output);
        static::assertStringContainsString('Stadt Musterstadt', $output);
        static::assertStringContainsString('Fiktive Solar GmbH', $output);
        // Natural persons never show up, not even their number
        static::assertStringNotContainsString('ABR900000000888', $output);
        // The largest operator comes first
        static::assertLessThan(strpos($output, 'Fiktive Solar GmbH'), strpos($output, 'Stadt Musterstadt'));
    }

    public function testFailsForMissingSource(): void
    {
        $tester = $this->tester();
        $tester->execute(['source' => '/nonexistent']);

        static::assertSame(Command::FAILURE, $tester->getStatusCode());
    }
}
