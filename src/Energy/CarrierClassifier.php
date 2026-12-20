<?php

declare(strict_types=1);

namespace App\Energy;

use App\Enum\EnergyCarrier;
use App\Enum\EnergyClass;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Renewable or fossil: the energy carrier of the register decides, not the kind of plant. A combined heat and power
 * unit that burns sewage gas is renewable, one that burns natural gas is not. The assignment lives in the config
 * (app.energy.renewable_carriers, app.energy.fossil_carriers); a carrier in neither list is unknown and never counts
 * as renewable.
 */
final readonly class CarrierClassifier
{
    /** @var array<string, EnergyClass> */
    private array $classes;

    /**
     * @param list<string> $renewable EnergyCarrier values
     * @param list<string> $fossil EnergyCarrier values
     */
    public function __construct(
        #[Autowire('%app.energy.renewable_carriers%')]
        array $renewable,
        #[Autowire('%app.energy.fossil_carriers%')]
        array $fossil,
    ) {
        $classes = [];
        foreach ([
            [$renewable, EnergyClass::Renewable],
            [$fossil,    EnergyClass::Fossil],
        ] as [$carriers, $class]) {
            foreach ($carriers as $value) {
                if (null === EnergyCarrier::tryFrom($value)) {
                    throw new InvalidArgumentException(sprintf('Unknown energy carrier "%s" in app.energy.*.', $value));
                }
                if (array_key_exists($value, $classes)) {
                    throw new InvalidArgumentException(sprintf(
                        'Energy carrier "%s" is listed more than once in app.energy.*.',
                        $value,
                    ));
                }
                $classes[$value] = $class;
            }
        }
        $this->classes = $classes;
    }

    public function classOf(EnergyCarrier $carrier): EnergyClass
    {
        return $this->classes[$carrier->value] ?? EnergyClass::Unknown;
    }

    public function renewable(EnergyCarrier $carrier): bool
    {
        return EnergyClass::Renewable === $this->classOf($carrier);
    }

    /**
     * @return array{renewable: list<string>, fossil: list<string>} German labels, for /methodik
     */
    public function labels(): array
    {
        $labels = ['renewable' => [], 'fossil' => []];
        foreach ($this->classes as $value => $class) {
            if (EnergyClass::Unknown !== $class) {
                $labels[$class->value][] = EnergyCarrier::from($value)->label();
            }
        }

        return $labels;
    }
}
