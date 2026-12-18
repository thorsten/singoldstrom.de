<?php

declare(strict_types=1);

namespace App\Tests\Unit\Consumption;

use App\Consumption\LoadProfileConverter;
use App\Tests\Support\XlsxBuilder;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class LoadProfileConverterTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/slp-' . uniqid() . '.xlsx';
    }

    #[Override]
    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testReadsMonthsDayTypesAndSlots(): void
    {
        $value = static fn(int $month, int $type, int $slot): float => ($month * 1000) + ($type * 100) + ($slot / 10);
        XlsxBuilder::write($this->file, ['H25' => $value, 'G25' => $value, 'L25' => $value]);

        $profiles = new LoadProfileConverter()->convert($this->file);

        static::assertSame(['H25', 'G25'], array_keys($profiles));
        static::assertCount(12, $profiles['H25']);
        static::assertSame(['SA', 'FT', 'WT'], array_keys($profiles['H25'][1]));
        static::assertCount(96, $profiles['G25'][12]['WT']);
        // March, FT (index 1), slot 10
        static::assertSame(3101.0, $profiles['H25'][3]['FT'][10]);
        static::assertSame(12209.5, $profiles['G25'][12]['WT'][95]);
    }

    public function testMissingSheetFails(): void
    {
        XlsxBuilder::write($this->file, ['H25' => static fn(): float => 1.0]);

        $this->expectException(RuntimeException::class);
        new LoadProfileConverter()->convert($this->file);
    }

    public function testUnexpectedDayTypeOrderFails(): void
    {
        // Only the label row is checked against SA/FT/WT; a file without it must not be read silently
        $zip = new ZipArchive();
        XlsxBuilder::write($this->file, ['H25' => static fn(): float => 1.0, 'G25' => static fn(): float => 1.0]);
        $zip->open($this->file);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('<t>SA</t>', '<t>WT</t>', $sheet));
        $zip->close();

        $this->expectException(RuntimeException::class);
        new LoadProfileConverter()->convert($this->file);
    }

    public function testMissingFileFails(): void
    {
        $this->expectException(RuntimeException::class);
        new LoadProfileConverter()->convert($this->file . '.missing');
    }
}
