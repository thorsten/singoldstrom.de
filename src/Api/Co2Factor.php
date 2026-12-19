<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Average CO2 emission factor of the German electricity mix (Umweltbundesamt) from the config. Without factor and
 * year, every CO2 figure stays hidden.
 */
final readonly class Co2Factor
{
    public function __construct(
        #[Autowire('%app.co2.factor_g_per_kwh%')]
        private ?float $gramsPerKwh,
        #[Autowire('%app.co2.year%')]
        private ?int $year,
        #[Autowire('%app.co2.source%')]
        private string $source,
        #[Autowire('%app.co2.url%')]
        private ?string $url,
    ) {}

    /**
     * @return array{gramsPerKwh: float, year: int, source: string, url: ?string}|null
     */
    public function meta(): ?array
    {
        if (null === $this->gramsPerKwh || null === $this->year) {
            return null;
        }

        return [
            'gramsPerKwh' => $this->gramsPerKwh,
            'year' => $this->year,
            'source' => $this->source,
            'url' => $this->url,
        ];
    }

    public function gramsPerKwh(): ?float
    {
        return null === $this->meta() ? null : $this->gramsPerKwh;
    }

    public function tonnes(float $kwh): ?float
    {
        $grams = $this->gramsPerKwh();

        return null === $grams ? null : ($kwh * $grams) / 1_000_000;
    }
}
