<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class HydroCalibrateCommandTest extends KernelTestCase
{
    private static function tester(): CommandTester
    {
        return new CommandTester(new Application(static::bootKernel())->find('app:hydro:calibrate'));
    }

    private static function file(string $content): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'gkd');
        file_put_contents($file, mb_convert_encoding($content, 'ISO-8859-1', 'UTF-8'));

        return $file;
    }

    public function testPrintsTheDesignFlowAndTheHoursPerYear(): void
    {
        $rows = "Messstellen-Name:;Türkheim\nDatum;Mittelwert;Prüfstatus\n";
        for (
            $day = new DateTimeImmutable('2025-01-01');
            $day <= new DateTimeImmutable('2026-01-10');
            $day = $day->modify('+1 day')
        ) {
            $rows .= $day->format('d.m.Y') . ";2,0;Geprüft\n";
        }
        $file = self::file($rows);
        $tester = self::tester();

        $status = $tester->execute(['gauge' => 'tuerkheim', 'file' => $file]);
        unlink($file);

        static::assertSame(Command::SUCCESS, $status);
        $output = $tester->getDisplay();
        static::assertStringContainsString('Türkheim', $output);
        static::assertStringContainsString('design_flow: 4.24', $output);
        static::assertStringContainsString('2025', $output);
        static::assertStringContainsString('4132', $output);
    }

    public function testUnknownGaugeAndMissingFileFail(): void
    {
        $tester = self::tester();

        static::assertSame(Command::FAILURE, $tester->execute(['gauge' => 'isar', 'file' => '/nonexistent']));
        static::assertStringContainsString('tuerkheim, langerringen', $tester->getDisplay());

        static::assertSame(Command::FAILURE, $tester->execute(['gauge' => 'tuerkheim', 'file' => '/nonexistent']));
        static::assertStringContainsString('/nonexistent', $tester->getDisplay());
    }

    public function testAnUnusableFileFailsWithTheReason(): void
    {
        $file = self::file("Datum;Mittelwert\n");
        $tester = self::tester();

        $status = $tester->execute(['gauge' => 'tuerkheim', 'file' => $file]);
        unlink($file);

        static::assertSame(Command::FAILURE, $status);
        static::assertStringContainsString('no daily values', $tester->getDisplay());
    }
}
