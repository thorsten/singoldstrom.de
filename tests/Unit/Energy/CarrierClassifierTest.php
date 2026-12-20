<?php

declare(strict_types=1);

namespace App\Tests\Unit\Energy;

use App\Energy\CarrierClassifier;
use App\Enum\EnergyCarrier;
use App\Enum\EnergyClass;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The energy carrier decides whether a unit is renewable. The assignment under test is the one of the real config.
 */
final class CarrierClassifierTest extends TestCase
{
    private static function fromConfig(): CarrierClassifier
    {
        /** @var array{parameters: array<string, mixed>} $config */
        $config = Yaml::parseFile(__DIR__ . '/../../../config/packages/singoldstrom.yaml');
        /** @var list<string> $renewable */
        $renewable = $config['parameters']['app.energy.renewable_carriers'];
        /** @var list<string> $fossil */
        $fossil = $config['parameters']['app.energy.fossil_carriers'];

        return new CarrierClassifier($renewable, $fossil);
    }

    /**
     * @return iterable<string, array{EnergyCarrier, EnergyClass}>
     */
    public static function carriers(): iterable
    {
        yield 'solar' => [EnergyCarrier::Solar, EnergyClass::Renewable];
        yield 'hydro' => [EnergyCarrier::Hydro, EnergyClass::Renewable];
        yield 'wind' => [EnergyCarrier::Wind, EnergyClass::Renewable];
        yield 'biomass, including biogas, sewage gas and landfill gas' => [
            EnergyCarrier::Biomass,
            EnergyClass::Renewable,
        ];
        yield 'natural gas' => [EnergyCarrier::NaturalGas, EnergyClass::Fossil];
        yield 'heating oil' => [EnergyCarrier::MineralOil, EnergyClass::Fossil];
        yield 'hard coal' => [EnergyCarrier::HardCoal, EnergyClass::Fossil];
        yield 'lignite' => [EnergyCarrier::Lignite, EnergyClass::Fossil];
        yield 'non-biogenic waste' => [EnergyCarrier::NonBiogenicWaste, EnergyClass::Fossil];
        yield 'other gases' => [EnergyCarrier::OtherGas, EnergyClass::Unknown];
        yield 'anything else' => [EnergyCarrier::Other, EnergyClass::Unknown];
    }

    #[DataProvider('carriers')]
    public function testConfiguredClass(EnergyCarrier $carrier, EnergyClass $expected): void
    {
        $classifier = self::fromConfig();

        static::assertSame($expected, $classifier->classOf($carrier));
        static::assertSame(EnergyClass::Renewable === $expected, $classifier->renewable($carrier));
    }

    public function testEveryCarrierIsCoveredByTheDataProvider(): void
    {
        $covered = array_map(static fn(array $row): EnergyCarrier => $row[0], iterator_to_array(self::carriers()));

        static::assertEqualsCanonicalizing(EnergyCarrier::cases(), array_values($covered));
    }

    public function testACarrierInNoListIsUnknownAndNotRenewable(): void
    {
        $classifier = new CarrierClassifier(['biomass'], []);

        static::assertSame(EnergyClass::Unknown, $classifier->classOf(EnergyCarrier::NaturalGas));
        static::assertFalse($classifier->renewable(EnergyCarrier::NaturalGas));
    }

    public function testRejectsUnknownCarriersInTheConfig(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown energy carrier "sunshine"');

        new CarrierClassifier(['sunshine'], []);
    }

    public function testRejectsACarrierThatIsBothRenewableAndFossil(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"biomass" is listed more than once');

        new CarrierClassifier(['biomass'], ['biomass']);
    }

    public function testLabelsForTheMethodologyPage(): void
    {
        static::assertSame(
            ['renewable' => ['Biomasse', 'Wind'], 'fossil' => ['Erdgas']],
            new CarrierClassifier(['biomass', 'wind'], ['natural_gas'])->labels(),
        );
    }
}
