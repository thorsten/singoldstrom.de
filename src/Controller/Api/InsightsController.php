<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\AccuracyProvider;
use App\Api\EegExpiryProvider;
use App\Api\OrientationProvider;
use App\Api\StorageProvider;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Evaluations beside the live dashboard: forecast accuracy, end of the EEG funding, orientation of the fleet,
 * battery storage in detail.
 */
final readonly class InsightsController
{
    public function __construct(
        private AccuracyProvider $accuracy,
        private EegExpiryProvider $eegExpiry,
        private OrientationProvider $orientation,
        private StorageProvider $storage,
    ) {}

    /**
     * Floats stay floats (0.0 instead of 0), so clients get stable types.
     */
    private static function json(mixed $data): JsonResponse
    {
        $response = new JsonResponse(null);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_PRESERVE_ZERO_FRACTION);

        return $response->setData($data);
    }

    #[Route('/api/accuracy', name: 'api_accuracy', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function accuracy(): JsonResponse
    {
        return self::json($this->accuracy->accuracy());
    }

    #[Route('/api/eeg-expiry', name: 'api_eeg_expiry', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function eegExpiry(): JsonResponse
    {
        return self::json($this->eegExpiry->expiry());
    }

    #[Route('/api/orientation', name: 'api_orientation', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function orientation(): JsonResponse
    {
        return self::json($this->orientation->orientation());
    }

    #[Route('/api/storage', name: 'api_storage', methods: ['GET'])]
    #[Cache(maxage: 3600, public: true)]
    public function storage(): JsonResponse
    {
        return self::json($this->storage->storage());
    }
}
