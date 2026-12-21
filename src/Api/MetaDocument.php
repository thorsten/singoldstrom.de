<?php

declare(strict_types=1);

namespace App\Api;

use App\Energy\CarrierClassifier;

/**
 * Complete answer of GET /api/meta: sources and imports plus every assumption shown on /methodik.
 * Shared by the API and by the data embedded into the start page.
 */
final readonly class MetaDocument
{
    public function __construct(
        private MetaProvider $meta,
        private ScenarioAssumptions $scenarioAssumptions,
        private CarrierClassifier $carriers,
        private EquivalentsMeta $equivalents,
        private Co2Factor $co2,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function document(): array
    {
        $meta = $this->meta->meta();
        $assumptions = is_array($meta['assumptions'] ?? null) ? $meta['assumptions'] : [];

        return [
            ...$meta,
            'assumptions' => [
                ...$assumptions,
                'scenario' => $this->scenarioAssumptions->assumptions(),
                // Energy carriers that count as renewable or fossil (app.energy.*); anything else is unknown
                'energyCarriers' => $this->carriers->labels(),
            ],
            'equivalents' => $this->equivalents->equivalents(),
            'co2' => $this->co2->meta(),
        ];
    }
}
