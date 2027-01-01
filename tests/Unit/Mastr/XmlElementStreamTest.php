<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mastr;

use App\Mastr\XmlElementStream;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class XmlElementStreamTest extends TestCase
{
    private string $file = '';

    #[Override]
    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'mastr');
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[TestWith(['UTF-16LE', "\xFF\xFE"])]
    #[TestWith(['UTF-8', ''])]
    public function testDropsInvalidCharactersAndKeepsEveryUnit(string $encoding, string $mark): void
    {
        $xml = '';
        // Long enough for many chunks, so some references are cut in two
        for ($id = 1; $id <= 3000; $id++) {
            $xml .= sprintf('<Unit><Id>%d</Id><Name>Dach&#x02; S&#xFC;d &amp;&#1; &#65;</Name></Unit>', $id);
        }
        $document = sprintf(
            '<?xml version="1.0" encoding="%s"?><Units>%s</Units>',
            'UTF-8' === $encoding ? 'utf-8' : 'utf-16',
            $xml,
        );
        file_put_contents($this->file, $mark . mb_convert_encoding($document, $encoding, 'UTF-8'));

        $units = iterator_to_array(XmlElementStream::read($this->file, 'Unit'), false);

        static::assertSame(array_map(strval(...), range(1, 3000)), array_column($units, 'Id'));
        static::assertSame(['Dach Süd & A'], array_values(array_unique(array_column($units, 'Name'))));
    }
}
