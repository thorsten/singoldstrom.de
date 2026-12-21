<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Review\MonthProvider;
use App\Review\ReviewProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Year review („Jahresrückblick“): available years and one year.
 */
final readonly class ReviewController
{
    public function __construct(
        private ReviewProvider $reviews,
        private MonthProvider $months,
    ) {}

    private static function json(mixed $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse(null, $status);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($data);
    }

    #[Route('/api/review', name: 'api_review_years', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function years(): JsonResponse
    {
        return self::json(['years' => $this->reviews->years()]);
    }

    #[Route('/api/review/{year}', name: 'api_review', requirements: ['year' => '\d{4}'], methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function review(int $year): JsonResponse
    {
        $review = $this->reviews->review($year);

        return (
            null === $review
                ? self::json(['error' => sprintf('Für %d liegt kein Rückblick vor.', $year)], 404)
                : self::json($review)
        );
    }

    #[Route('/api/months', name: 'api_months', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function months(): JsonResponse
    {
        return self::json(['months' => $this->months->months()]);
    }

    #[Route(
        '/api/months/{month}',
        name: 'api_month',
        requirements: ['month' => '\d{4}-(0[1-9]|1[0-2])'],
        methods: ['GET'],
    )]
    #[Cache(maxage: 3600, public: true)]
    public function month(string $month): JsonResponse
    {
        $report = $this->months->month($month);

        return (
            null === $report
                ? self::json(['error' => sprintf('Für %s liegt kein Monatsbericht vor.', $month)], 404)
                : self::json($report)
        );
    }
}
