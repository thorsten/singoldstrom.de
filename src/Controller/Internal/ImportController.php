<?php

declare(strict_types=1);

namespace App\Controller\Internal;

use App\Entity\ImportRun;
use App\Enum\ImportStatus;
use App\Import\ChargingImporter;
use App\Import\ChargingTariffImporter;
use App\Import\MastrImporter;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Receives the filtered data from the GitHub Actions import workflows.
 */
final readonly class ImportController
{
    public function __construct(
        private MastrImporter $mastrImporter,
        private ChargingImporter $chargingImporter,
        private ChargingTariffImporter $tariffImporter,
    ) {}

    #[Route('/api/internal/import/mastr', name: 'internal_import_mastr', methods: ['POST'])]
    public function mastr(Request $request): JsonResponse
    {
        $payload = $this->decode($request);
        if (null === $payload) {
            return new JsonResponse(['status' => 'failed', 'message' => 'Body must be a JSON object.'], 400);
        }

        $run = $this->mastrImporter->import($payload, $request->query->getBoolean('force'));

        return $this->respond($run, MastrImporter::isSuccess($run));
    }

    #[Route('/api/internal/import/charging', name: 'internal_import_charging', methods: ['POST'])]
    public function charging(Request $request): JsonResponse
    {
        $payload = $this->decode($request);
        if (null === $payload) {
            return new JsonResponse(['status' => 'failed', 'message' => 'Body must be a JSON object.'], 400);
        }

        $run = $this->chargingImporter->import($payload);

        return $this->respond($run, ImportStatus::Success === $run->status);
    }

    #[Route('/api/internal/import/charging-tariffs', name: 'internal_import_charging_tariffs', methods: ['POST'])]
    public function chargingTariffs(Request $request): JsonResponse
    {
        $payload = $this->decode($request);
        if (null === $payload) {
            return new JsonResponse(['status' => 'failed', 'message' => 'Body must be a JSON object.'], 400);
        }

        $run = $this->tariffImporter->import($payload);

        return $this->respond($run, ImportStatus::Success === $run->status);
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function decode(Request $request): ?array
    {
        try {
            $data = json_decode($request->getContent(), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    private function respond(ImportRun $run, bool $success): JsonResponse
    {
        return new JsonResponse(
            [
                'status' => $run->status->value,
                'rowCount' => $run->rowCount,
                'message' => $run->message,
            ],
            $success ? 200 : 422,
        );
    }
}
