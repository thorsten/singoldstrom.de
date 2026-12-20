<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Mastr\MastrDownloader;
use Override;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use ZipArchive;

final class MastrExtractCommandTest extends KernelTestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/mastr';

    private string $dir;

    #[Override]
    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/mastr-cmd-' . uniqid();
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
        return new CommandTester(new Application(static::bootKernel())->find('app:mastr:extract'));
    }

    public function testWritesJsonFromUnpackedExport(): void
    {
        $output = $this->dir . '/out.json';
        $tester = $this->tester();
        $tester->execute(['source' => self::FIXTURES, '--output' => $output]);

        $tester->assertCommandIsSuccessful();
        $data = json_decode((string) file_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
        static::assertCount(7, $data['pvUnits']);
        static::assertCount(5, $data['storageUnits']);
        static::assertCount(2, $data['hydroUnits']);
        static::assertCount(5, $data['generationUnits']);
        static::assertSame('09772200', $data['meta']['municipalityKey']);
        static::assertStringContainsString('Operating kWp', $tester->getDisplay());
        // Sums for the comparison "kWp per inhabitant": written to the file and shown
        static::assertSame(['09772200', '09772125', '09772163', '09772'], array_column($data['comparison'], 'key'));
        static::assertSame(['key' => '09772125', 'kwp' => 10.0, 'units' => 1], $data['comparison'][1]);
        static::assertMatchesRegularExpression('/Comparison 09772125\s+10,0 kWp in 1 units/', $tester->getDisplay());
        static::assertMatchesRegularExpression('/Comparison 09772\s+808,1 kWp in 8 units/', $tester->getDisplay());
        // The test config lists ABR900000000888, which the fixture registers as a natural person
        static::assertStringContainsString('natural person', $tester->getDisplay());
        // One solar unit and three combined heat and power units of the municipal operator
        static::assertSame(4, $data['meta']['stats']['municipalUnits']);
        // SEE…505 burns „andere Gase“: neither renewable nor fossil by the config
        static::assertSame(1, $data['meta']['stats']['generationCarrierUnclassified']);
        static::assertStringContainsString('SEE900000000505', $tester->getDisplay());
        static::assertStringContainsString('does not count as renewable', $tester->getDisplay());
    }

    public function testDownloadsExportFirst(): void
    {
        $zipFile = $this->dir . '/fixture.zip';
        $zip = new ZipArchive();
        $zip->open($zipFile, ZipArchive::CREATE);
        foreach ([
            'Katalogwerte',
            'EinheitenSolar_1',
            'EinheitenSolar_2',
            'EinheitenStromSpeicher_1',
            'AnlagenStromSpeicher_1',
            'EinheitenWasser',
            'EinheitenBiomasse',
            'EinheitenVerbrennung',
        ] as $name) {
            $zip->addFile(self::FIXTURES . '/' . $name . '.xml', $name . '.xml');
        }
        $zip->close();

        $page = '<a href="https://download.marktstammdatenregister.de/Gesamtdatenexport_20261214_25.2.zip">Download</a>';
        $client = new MockHttpClient([new MockResponse($page), new MockResponse((string) file_get_contents($zipFile))]);
        $kernel = static::bootKernel();
        static::getContainer()->set(MastrDownloader::class, new MastrDownloader($client));

        $tester = new CommandTester(new Application($kernel)->find('app:mastr:extract'));
        $tester->execute([
            'source' => $this->dir . '/export',
            '--output' => $this->dir . '/out.json',
            '--download' => true,
        ]);

        static::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $data = json_decode((string) file_get_contents($this->dir . '/out.json'), true, flags: JSON_THROW_ON_ERROR);
        static::assertSame('Gesamtdatenexport_20261214_25.2.zip', $data['meta']['source']);
        static::assertCount(7, $data['pvUnits']);
        static::assertCount(5, $data['storageUnits']);
        static::assertCount(2, $data['hydroUnits']);
        static::assertCount(5, $data['generationUnits']);
        static::assertFileExists($this->dir . '/export/Gesamtdatenexport_20261214_25.2.zip');
        static::assertStringContainsString('MB/s', $tester->getDisplay());
    }

    public function testFailsForMissingDirectory(): void
    {
        $tester = $this->tester();
        $tester->execute(['source' => $this->dir . '/missing']);

        static::assertSame(1, $tester->getStatusCode());
    }

    public function testFailsWhenNothingMatches(): void
    {
        $tester = $this->tester();
        $tester->execute(['source' => $this->dir, '--output' => $this->dir . '/out.json']);

        static::assertSame(1, $tester->getStatusCode());
        static::assertStringContainsString('municipality_key', $tester->getDisplay());
    }
}
