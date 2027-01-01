<?php

declare(strict_types=1);

namespace App\Plants;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Display rule of the plant map (Phase 11, binding): a unit becomes its own point only if it is in operation, has public
 * coordinates (the register publishes them above 30 kW) and either belongs to an organisation or is of a kind that is
 * always shown (ground-mounted PV, hydropower, battery storage). Operator names only for organisations. Operators
 * whose company name contains names of persons (app.mastr.excluded_operators) already arrive here as natural persons.
 * Everything else in operation only counts in the city-wide aggregate.
 */
final readonly class PlantVisibility
{
    /** @var list<PlantKind> */
    private array $alwaysShown;

    /**
     * @param list<string> $alwaysShownKinds PlantKind values (app.plants.always_shown_kinds)
     */
    public function __construct(
        #[Autowire('%app.plants.always_shown_kinds%')]
        array $alwaysShownKinds,
        #[Autowire('%app.plants.show_organisations%')]
        private bool $showOrganisations,
    ) {
        $this->alwaysShown = array_values(array_filter(array_map(PlantKind::tryFrom(...), $alwaysShownKinds)));
    }

    public function decide(
        PlantKind $kind,
        bool $organisation,
        bool $operating,
        ?float $latitude,
        ?float $longitude,
    ): PlantDecision {
        $point =
            $operating
            && null !== $latitude
            && null !== $longitude
            && ($this->showOrganisations && $organisation || in_array($kind, $this->alwaysShown, true));

        return new PlantDecision(point: $point, showName: $point && $organisation, aggregated: $operating && !$point);
    }
}
