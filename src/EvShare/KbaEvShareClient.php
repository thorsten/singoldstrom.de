<?php

declare(strict_types=1);

namespace App\EvShare;

use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Share of electric cars per municipality from the KBA statistics portal (ArcGIS feature service, no key).
 * Rows with a KBA sign (ZS_*, e.g. "." = not published) or without a value are dropped.
 */
final readonly class KbaEvShareClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%app.ev_share.endpoint%')]
        private string $endpoint,
    ) {}

    /**
     * @param list<string> $ags official municipality keys (8 digits)
     *
     * @return list<array{ags: string, municipality: string, period: string, share: float}> period as YYYY-MM
     */
    public function fetch(array $ags): array
    {
        foreach ($ags as $key) {
            if (1 !== preg_match('/^\d{8}$/', $key)) {
                throw new InvalidArgumentException(sprintf('Invalid AGS "%s".', $key));
            }
        }

        try {
            $data = $this->httpClient->request('GET', $this->endpoint, [
                'query' => [
                    'where' => "AGS IN ('" . implode("','", $ags) . "')",
                    'outFields' => 'AGS,Gemeinde,Berichtszeitpunkt,Pkw_Elektro_Anteil,ZS_Pkw_Elektro_Anteil',
                    'orderByFields' => 'AGS,Berichtszeitpunkt',
                    'returnGeometry' => 'false',
                    'f' => 'json',
                ],
                'timeout' => 30,
            ])->toArray();
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException('KBA: ' . $exception->getMessage(), 0, $exception);
        }

        $error = $data['error'] ?? null;
        if (is_array($error)) {
            $message = $error['message'] ?? null;
            throw new RuntimeException('KBA: ' . (is_string($message) ? $message : 'unknown error'));
        }

        $rows = [];
        foreach (is_array($data['features'] ?? null) ? $data['features'] : [] as $feature) {
            $row = KbaRow::parse(
                is_array($feature) && is_array($feature['attributes'] ?? null) ? $feature['attributes'] : [],
            );
            if (null !== $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
