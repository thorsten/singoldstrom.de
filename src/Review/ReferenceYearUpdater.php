<?php

declare(strict_types=1);

namespace App\Review;

use App\Api\LocalTime;
use App\Entity\ImportRun;
use App\Enum\ImportType;
use App\Import\ImportFinishedEvent;
use App\Repository\ImportRunRepository;
use App\Scenario\ReferenceYearBuilder;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

/**
 * Builds last year's reference file for the year review on the server, so nobody has to run
 * app:scenario:build-reference by hand in January. Runs inside the irradiance cron: from the configured day of January
 * on, as long as no usable file for last year exists; after a failure at most once per hour.
 */
final readonly class ReferenceYearUpdater
{
    private const int RETRY_MINUTES = 60;

    public function __construct(
        private ReferenceYearBuilder $builder,
        private ReferenceYearFiles $files,
        private ImportRunRepository $importRuns,
        private EventDispatcherInterface $dispatcher,
        private ClockInterface $clock,
        private LocalTime $time,
        #[Autowire('%app.review.build_from_day%')]
        private int $buildFromDay,
    ) {}

    /**
     * @return ImportRun|null null if nothing is due
     */
    public function updateIfDue(): ?ImportRun
    {
        $today = $this->time->today();
        $year = (int) $today->format('Y') - 1;
        if (1 !== (int) $today->format('n') || (int) $today->format('j') < $this->buildFromDay) {
            return null;
        }
        if (null !== $this->files->pvPerKwp($year) || $this->triedRecently()) {
            return null;
        }

        $run = new ImportRun(ImportType::ReferenceYear, $this->clock->now());
        $this->importRuns->save($run);
        try {
            $path = $this->files->generatedPath($year);
            if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0o775, true) && !is_dir(dirname($path))) {
                throw new RuntimeException('cannot create ' . dirname($path));
            }
            $data = $this->builder->build($year);
            file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION) . "\n");
            $run->succeed(count($data['pvPerKwp']), $this->clock->now(), sprintf('reference year %d', $year));
        } catch (Throwable $exception) {
            $run->fail($exception->getMessage(), $this->clock->now());
        }
        $this->importRuns->save($run);
        $this->dispatcher->dispatch(new ImportFinishedEvent($run));

        return $run;
    }

    private function triedRecently(): bool
    {
        $last = $this->importRuns->findLatest(ImportType::ReferenceYear);

        return (
            null !== $last
            && ($this->clock->now()->getTimestamp() - $last->startedAt->getTimestamp()) < (self::RETRY_MINUTES * 60)
        );
    }
}
