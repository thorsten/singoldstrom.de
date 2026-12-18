<?php

declare(strict_types=1);

namespace App\Mastr;

use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Finds and downloads the MaStR full export (the extractor reads it straight from the ZIP).
 * The file name contains the export date, so the link is read from the download page.
 */
final readonly class MastrDownloader
{
    public const string DOWNLOAD_PAGE = 'https://www.marktstammdatenregister.de/MaStR/Datendownload';

    /** Report progress every 100 MB, so a stalled download is visible in the GitHub Actions log. */
    public const int PROGRESS_STEP = 100 * 1024 * 1024;

    public function __construct(
        private HttpClientInterface $httpClient,
        private int $progressStep = self::PROGRESS_STEP,
    ) {}

    public function locateExportUrl(): string
    {
        $html = $this->httpClient->request('GET', self::DOWNLOAD_PAGE)->getContent();
        $match = [];
        if (1 !== preg_match('/href="([^"]*Gesamtdatenexport_\d{8}[^"]*\.zip)"/i', $html, $match)) {
            throw new RuntimeException('No Gesamtdatenexport link found on ' . self::DOWNLOAD_PAGE);
        }

        $url = html_entity_decode($match[1]);
        if (str_starts_with($url, '/')) {
            $url = 'https://www.marktstammdatenregister.de' . $url;
        }

        return $url;
    }

    /**
     * @param (callable(DownloadProgress): void)|null $onProgress called every progress step and once at the end
     */
    public function download(string $url, string $target, ?callable $onProgress = null): void
    {
        $handle = fopen($target . '.part', 'wb');
        if (false === $handle) {
            throw new RuntimeException('Cannot write ' . $target);
        }

        $start = hrtime(true);
        $bytes = 0;
        $nextReport = $this->progressStep;
        $total = null;

        try {
            $response = $this->httpClient->request('GET', $url, ['timeout' => 120, 'max_duration' => 0]);
            foreach ($this->httpClient->stream($response) as $chunk) {
                if ($chunk->isFirst()) {
                    $length = $response->getHeaders(false)['content-length'][0] ?? null;
                    $total = null === $length ? null : (int) $length;
                }

                $content = $chunk->getContent();
                fwrite($handle, $content);
                $bytes += strlen($content);

                if (null !== $onProgress && ($bytes >= $nextReport || $chunk->isLast())) {
                    $onProgress(new DownloadProgress($bytes, $total, (hrtime(true) - $start) / 1e9));
                    while ($nextReport <= $bytes) {
                        $nextReport += $this->progressStep;
                    }
                }
            }
        } finally {
            fclose($handle);
        }

        rename($target . '.part', $target);
    }
}
