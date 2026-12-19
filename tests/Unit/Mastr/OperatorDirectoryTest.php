<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mastr;

use App\Mastr\OperatorDirectory;
use PHPUnit\Framework\TestCase;

final class OperatorDirectoryTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mastr';

    private const array CATALOG = ['517' => 'Natürliche Person', '518' => 'Organisation'];

    public function testLooksUpNamesAndPersonType(): void
    {
        $result = new OperatorDirectory()->lookup(
            self::FIXTURES,
            self::CATALOG,
            [
                'ABR900000000777',
                'ABR900000000888',
                'ABR000',
            ],
        );

        static::assertSame(['name' => 'Stadt Musterstadt', 'naturalPerson' => false], $result['ABR900000000777']);
        static::assertSame(['name' => '', 'naturalPerson' => true], $result['ABR900000000888']);
        static::assertArrayNotHasKey('ABR000', $result);
        static::assertArrayNotHasKey('ABR900000000999', $result);
    }

    public function testUnknownPersonTypeCountsAsPerson(): void
    {
        $result = new OperatorDirectory()->lookup(self::FIXTURES, [], ['ABR900000000777']);

        static::assertTrue($result['ABR900000000777']['naturalPerson']);
        static::assertSame('', $result['ABR900000000777']['name']);
    }

    public function testPlainTextPersonTypeIsUnderstood(): void
    {
        $directory = sys_get_temp_dir() . '/mastr-actors-' . uniqid();
        mkdir($directory);
        file_put_contents(
            $directory . '/Marktakteure_1.xml',
            '<Marktakteure><Marktakteur><MarktakteurMastrNummer>ABR1</MarktakteurMastrNummer>'
            . '<Personenart>Organisation</Personenart><Firmenname> Stadtwerke </Firmenname></Marktakteur></Marktakteure>',
        );

        try {
            $result = new OperatorDirectory()->lookup($directory, [], ['ABR1']);
            static::assertSame(['name' => 'Stadtwerke', 'naturalPerson' => false], $result['ABR1']);
        } finally {
            unlink($directory . '/Marktakteure_1.xml');
            rmdir($directory);
        }
    }

    public function testNothingToLookUp(): void
    {
        static::assertSame([], new OperatorDirectory()->lookup(self::FIXTURES, self::CATALOG, []));
    }
}
