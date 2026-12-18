<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Tests\Support\XlsxBuilder;
use Override;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class LoadProfilesConvertCommandTest extends KernelTestCase
{
    private string $dir;

    #[Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/slp-cmd-' . uniqid();
        mkdir($this->dir);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->dir);
        parent::tearDown();
    }

    private function tester(): CommandTester
    {
        return new CommandTester(new Application(static::bootKernel())->find('app:load-profiles:convert'));
    }

    public function testWritesTheJsonFile(): void
    {
        $one = static fn(): float => 1.5;
        XlsxBuilder::write($this->dir . '/slp.xlsx', ['H25' => $one, 'G25' => $one]);

        $tester = $this->tester();
        $tester->execute(['source' => $this->dir . '/slp.xlsx', '--output' => $this->dir . '/out.json']);

        static::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $data = json_decode((string) file_get_contents($this->dir . '/out.json'), true, flags: JSON_THROW_ON_ERROR);
        static::assertSame(1_000_000, $data['meta']['normalizedTo']);
        static::assertSame(1.5, $data['profiles']['G25']['7']['SA'][0]);
    }

    public function testFailsForBrokenFile(): void
    {
        file_put_contents($this->dir . '/broken.xlsx', 'no zip');

        $tester = $this->tester();
        $tester->execute(['source' => $this->dir . '/broken.xlsx', '--output' => $this->dir . '/out.json']);

        static::assertSame(1, $tester->getStatusCode());
        static::assertFileDoesNotExist($this->dir . '/out.json');
    }
}
