<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Tests\Functional\EvShare\EvShareUpdaterTest;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class EvShareFetchCommandTest extends KernelTestCase
{
    public function testFetchesAndReportsWarnings(): void
    {
        $kernel = static::bootKernel();
        EvShareUpdaterTest::mockKba();
        $tester = new CommandTester(new Application($kernel)->find('app:ev-share:fetch'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('3 rows', $tester->getDisplay());
        static::assertStringContainsString('no rows for 09772163', $tester->getDisplay());
    }

    public function testFailsWhenTheKbaFails(): void
    {
        $kernel = static::bootKernel();
        EvShareUpdaterTest::mockKba([new JsonMockResponse(['error' => ['message' => 'down']])]);
        $tester = new CommandTester(new Application($kernel)->find('app:ev-share:fetch'));
        $tester->execute([]);

        static::assertSame(Command::FAILURE, $tester->getStatusCode());
        static::assertStringContainsString('down', $tester->getDisplay());
    }
}
