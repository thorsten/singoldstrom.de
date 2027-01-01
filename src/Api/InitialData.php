<?php

declare(strict_types=1);

namespace App\Api;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * API answers the start page needs for its first picture (live tile, key figures and the data status in the footer). The shell embeds them, so the
 * largest text of the page does not wait for a second round trip. Keys are the addresses the frontend would fetch.
 */
final readonly class InitialData
{
    public function __construct(
        private SummaryProvider $summary,
        private MetaDocument $meta,
        private LoggerInterface $logger,
    ) {}

    /**
     * Null when anything fails: the shell must render without a database, the page then loads its data as before.
     *
     * @return ?array<string, array<string, mixed>>
     */
    public function home(): ?array
    {
        try {
            return [
                '/api/summary' => $this->summary->summary(),
                '/api/meta' => $this->meta->document(),
            ];
        } catch (Throwable $error) {
            $this->logger->warning('Initial data for the start page failed', ['exception' => $error]);

            return null;
        }
    }
}
