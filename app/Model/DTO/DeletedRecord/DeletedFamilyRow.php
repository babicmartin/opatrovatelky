<?php declare(strict_types=1);

namespace App\Model\DTO\DeletedRecord;

use App\Model\Enum\Family\FamilyType;
use DateTimeImmutable;

/**
 * A deleted family or project. Who deleted it and when is unknown for records deleted before the change log existed.
 */
final readonly class DeletedFamilyRow
{
	public function __construct(
		public int $id,
		public string $clientNumber,
		public string $name,
		public string $surname,
		public FamilyType $type,
		public string $partnerName,
		public string $statusLabel,
		public string $statusColor,
		public string $deletedByName,
		public ?DateTimeImmutable $deletedAt,
	) {
	}
}
