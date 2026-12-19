<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WeatherHourRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Hourly air temperature (2 m) for the heat pump weather. Written via DBAL by WeatherHourRepository::upsert().
 */
#[ORM\Entity(repositoryClass: WeatherHourRepository::class)]
#[ORM\Table(name: 'weather_hour')]
#[ORM\UniqueConstraint(name: 'uniq_weather_hour_hour', columns: ['hour'])]
class WeatherHour
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    /** Start of the hour, UTC */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $hour;

    #[ORM\Column(type: Types::FLOAT)]
    public private(set) float $temperatureC = 0.0;

    /** forecast or archive; archive rows are never overwritten by the forecast */
    #[ORM\Column(length: 8)]
    public private(set) string $source = 'forecast';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $updatedAt;

    public function __construct(DateTimeImmutable $hour, DateTimeImmutable $updatedAt)
    {
        $this->hour = $hour;
        $this->updatedAt = $updatedAt;
    }
}
