<?php

declare(strict_types=1);

namespace App\Hydro;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Discharge table of one gauge from the Hochwassernachrichtendienst Bayern (HTML, 15-minute values, about a week).
 * The page names no time zone; the times are read as local time (verified in winter, see docs/PLAN.md).
 */
final readonly class HndClient
{
    private const string TABLE = 'class="tblsort"';
    private const string ROW = '~<tr[^>]*>\s*<td[^>]*>\s*(\d{2}\.\d{2}\.\d{4} \d{2}:\d{2})\s*</td>\s*<td[^>]*>\s*([^<]*?)\s*</td>~u';
    private const string NUMBER = '/^\d{1,3}(\.\d{3})*(,\d+)?$|^\d+(,\d+)?$/';

    private DateTimeZone $zone;

    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.timezone%')]
        string $timezone,
    ) {
        $this->zone = new DateTimeZone($timezone);
    }

    /**
     * @return array<int, float> unix timestamp (UTC) => m³/s
     */
    public function fetch(string $url): array
    {
        $html = $this->httpClient->request('GET', $url, ['timeout' => 30])->getContent();
        if (!str_contains($html, self::TABLE)) {
            throw new RuntimeException('HND page has no discharge table');
        }

        $matches = [];
        preg_match_all(self::ROW, $html, $matches, PREG_SET_ORDER);
        $flows = [];
        foreach ($matches as [, $date, $value]) {
            $at = DateTimeImmutable::createFromFormat('!d.m.Y H:i', $date, $this->zone);
            // createFromFormat rolls impossible dates over (32.13.): compare with the input
            if (false === $at || $at->format('d.m.Y H:i') !== $date || 1 !== preg_match(self::NUMBER, $value)) {
                continue;
            }
            $flows[$at->getTimestamp()] = (float) str_replace(['.', ','], ['', '.'], $value);
        }
        if ([] === $flows) {
            throw new RuntimeException('HND discharge table has no valid row');
        }

        return $flows;
    }
}
