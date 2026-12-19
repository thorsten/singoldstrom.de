<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ImportStatus;
use App\Enum\ImportType;
use App\Import\UnitChanges;
use App\Repository\ImportRunRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Entity(repositoryClass: ImportRunRepository::class)]
#[ORM\Table(name: 'import_run')]
#[ORM\Index(name: 'idx_import_run_type_started', columns: ['type', 'started_at'])]
class ImportRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 16, enumType: ImportType::class)]
    public private(set) ImportType $type;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public private(set) DateTimeImmutable $startedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $finishedAt = null;

    #[ORM\Column(length: 16, enumType: ImportStatus::class)]
    public private(set) ImportStatus $status = ImportStatus::Running;

    #[ORM\Column]
    public private(set) int $rowCount = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public private(set) ?string $message = null;

    /** @var array<array-key, mixed>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $changes = null;

    public function __construct(ImportType $type, DateTimeImmutable $startedAt)
    {
        $this->type = $type;
        $this->startedAt = $startedAt;
    }

    public function succeed(
        int $rowCount,
        DateTimeImmutable $finishedAt,
        ?string $message = null,
        ?UnitChanges $changes = null,
    ): void {
        $this->status = ImportStatus::Success;
        $this->rowCount = $rowCount;
        $this->finishedAt = $finishedAt;
        $this->message = $message;
        $this->changes = $changes?->toArray();
    }

    /** Additions and removals compared with the previous successful import; null if unknown */
    public function changes(): ?UnitChanges
    {
        if (null === $this->changes) {
            return null;
        }

        try {
            return UnitChanges::fromArray($this->changes);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function fail(string $message, DateTimeImmutable $finishedAt): void
    {
        $this->status = ImportStatus::Failed;
        $this->finishedAt = $finishedAt;
        $this->message = mb_substr($message, 0, 2000);
    }
}
