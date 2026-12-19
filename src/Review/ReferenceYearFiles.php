<?php

declare(strict_types=1);

namespace App\Review;

use App\Scenario\ReferenceYear;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reference year files (reference-YYYY.json) usable for the year review: the year inside matches the file name and
 * there is one value per hour of that year (UTC). Checked-in files (app:scenario:build-reference) win over the ones
 * the server built itself (ReferenceYearUpdater).
 */
final readonly class ReferenceYearFiles
{
    public function __construct(
        #[Autowire('%app.review.directory%')]
        private string $directory,
        #[Autowire('%app.review.generated_directory%')]
        private string $generatedDirectory,
    ) {}

    /** Where ReferenceYearUpdater writes the file of a year */
    public function generatedPath(int $year): string
    {
        return sprintf('%s/reference-%d.json', $this->generatedDirectory, $year);
    }

    /**
     * @return list<int> newest first
     */
    public function years(): array
    {
        $years = [];
        foreach ([$this->directory, $this->generatedDirectory] as $directory) {
            $files = glob($directory . '/reference-*.json');
            foreach (false === $files ? [] : $files as $file) {
                if (1 !== preg_match('/reference-(\d{4})\.json$/', $file, $match)) {
                    continue;
                }
                $year = (int) $match[1];
                if (null !== $this->pvPerKwp($year)) {
                    $years[$year] = $year;
                }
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
        return (
            self::read(sprintf('%s/reference-%d.json', $this->directory, $year), $year) ?? self::read(
                $this->generatedPath($year),
                $year,
            )
        );
    }

    /** Unix timestamp of 1 January 00:00 UTC */
    public static function start(int $year): int
    {
        return new DateTimeImmutable(sprintf('%d-01-01 00:00:00', $year), new DateTimeZone('UTC'))->getTimestamp();
    }

    /**
     * @return list<float>|null
     */
    private static function read(string $file, int $year): ?array
    {
        $data = new ReferenceYear($file)->load();
        if (null === $data || $data['year'] !== $year) {
            return null;
        }

        return count($data['pvPerKwp']) === self::hours($year) ? $data['pvPerKwp'] : null;
    }

    private static function hours(int $year): int
    {
        return intdiv(self::start($year + 1) - self::start($year), 3600);
    }
}
