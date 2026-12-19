<?php

declare(strict_types=1);

namespace App\Review;

use App\Scenario\ReferenceYear;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reference year files (reference-YYYY.json from app:scenario:build-reference) usable for the year review: the year
 * inside matches the file name and there is one value per hour of that year (UTC).
 */
final readonly class ReferenceYearFiles
{
    public function __construct(
        #[Autowire('%app.review.directory%')]
        private string $directory,
    ) {}

    /**
     * @return list<int> newest first
     */
    public function years(): array
    {
        $years = [];
        $files = glob($this->directory . '/reference-*.json');
        foreach (false === $files ? [] : $files as $file) {
            if (1 !== preg_match('/reference-(\d{4})\.json$/', $file, $match)) {
                continue;
            }
            $year = (int) $match[1];
            if (null !== $this->pvPerKwp($year)) {
                $years[] = $year;
            }
        }
        rsort($years);

        return $years;
    }

    /**
     * @return list<float>|null hour i covers [1 Jan 00:00 UTC + i h, + 1 h)
     */
    public function pvPerKwp(int $year): ?array
    {
        $data = new ReferenceYear(sprintf('%s/reference-%d.json', $this->directory, $year))->load();
        if (null === $data || $data['year'] !== $year) {
            return null;
        }
        return count($data['pvPerKwp']) === self::hours($year) ? $data['pvPerKwp'] : null;
    }

    /** Unix timestamp of 1 January 00:00 UTC */
    public static function start(int $year): int
    {
        return new DateTimeImmutable(sprintf('%d-01-01 00:00:00', $year), new DateTimeZone('UTC'))->getTimestamp();
    }

    private static function hours(int $year): int
    {
        return intdiv(self::start($year + 1) - self::start($year), 3600);
    }
}
