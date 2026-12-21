<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Charging\Tariff\ChargingTariffExtractor;
use App\Charging\Tariff\LiveEvseDirectory;
use App\Charging\Tariff\OcpdbReader;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ChargingTariffExtractCommandTest extends KernelTestCase
{
    /**
     * @param array<string, mixed> $answers JSON by URL fragment; anything else answers HTTP 503
     */
    private function tester(array $answers): CommandTester
    {
        $kernel = static::bootKernel();
        $http = new MockHttpClient(static function (string $_method, string $url) use ($answers): MockResponse {
            foreach ($answers as $fragment => $answer) {
                if (str_contains($url, $fragment)) {
                    return new MockResponse(json_encode($answer, JSON_THROW_ON_ERROR));
                }
            }

            return new MockResponse('', ['http_code' => 503]);
        });
        static::getContainer()->set(ChargingTariffExtractor::class, self::build(
            $http,
            new MockClock('2026-12-21 03:30:00'),
            ['datex2_ecomovement'],
        ));

        return new CommandTester(new Application($kernel)->find('app:charging:tariffs:extract'));
    }

    /** @return array<string, mixed> */
    private static function locations(): array
    {
        return [
            'items' => [[
                'source' => 'datex2_ecomovement',
                'evses' => [['uid' => '101', 'evse_id' => 'DE*DES*E1']],
            ]],
            'next_path' => null,
        ];
    }

    public function testWritesTheTariffsOfTheLivePoints(): void
    {
        $output = sys_get_temp_dir() . '/tariffs-' . uniqid() . '.json';
        $tester = $this->tester([
            '/public/v1/locations' => self::locations(),
            '/tariff-associations' => [
                'items' => [[
                    'tariff_id' => 'T1',
                    'audience' => 'AD_HOC_PAYMENT',
                    'last_updated' => '2026-11-18T13:09:36+00:00',
                    'evses' => [['evse_uid' => '101']],
                ]],
                'next_path' => null,
            ],
            '/tariffs/T1' => [
                'currency' => 'EUR',
                'last_updated' => '2026-11-18T13:09:36Z',
                'elements' => [[
                    'price_components' => [[
                        'type' => 'ENERGY',
                        'price' => 0.66,
                        'taxes' => [['name' => 'VAT', 'percentage' => '19']],
                        'tax_included' => false,
                    ]],
                ]],
            ],
        ]);

        $tester->execute(['--output' => $output]);

        $tester->assertCommandIsSuccessful();
        static::assertStringContainsString('1 of 1 live charge points', $tester->getDisplay());
        $data = json_decode((string) file_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
        unlink($output);
        static::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/',
            $data['fetchedAt'],
        );
        static::assertSame(
            [[
                'evseId' => 'DE*DES*E1',
                'energyPrice' => 0.66,
                'vatPercent' => 19.0,
                'taxIncluded' => false,
                'timeFee' => false,
                'updatedAt' => '2026-11-18T13:09:36+00:00',
            ]],
            $data['tariffs'],
        );
    }

    public function testFailsWithoutWritingWhenTheSourceFails(): void
    {
        $output = sys_get_temp_dir() . '/tariffs-' . uniqid() . '.json';
        $tester = $this->tester([]);

        static::assertSame(1, $tester->execute(['--output' => $output]));
        static::assertStringContainsString('HTTP 503', $tester->getDisplay());
        static::assertFileDoesNotExist($output);
    }

    public function testFailsWhenNoTariffIsFound(): void
    {
        $output = sys_get_temp_dir() . '/tariffs-' . uniqid() . '.json';
        $tester = $this->tester([
            '/public/v1/locations' => self::locations(),
            '/tariff-associations' => ['items' => [], 'next_path' => null],
        ]);

        static::assertSame(1, $tester->execute(['--output' => $output]));
        static::assertStringContainsString('No ad hoc tariff', $tester->getDisplay());
        static::assertFileDoesNotExist($output);
    }

    /** @param list<string> $sources */
    private static function build(MockHttpClient $http, MockClock $clock, array $sources): ChargingTariffExtractor
    {
        $reader = new OcpdbReader($http, $clock, 'https://api.mobidata-bw.de/ocpdb', 3);

        return new ChargingTariffExtractor($reader, new LiveEvseDirectory($reader, 48.1789, 10.7578, 5.0, $sources));
    }
}
