<?php declare(strict_types=1);

namespace App\Model\DTO\DeletedRecord;

use DateTimeImmutable;

/**
 * A deleted turnus. Who deleted it and when is unknown for records deleted before the change log existed.
 */
final readonly class DeletedTurnusRow
{
	public function __construct(
		public int $id,
		public string $familyName,
		public bool $isFamilyDeleted,
		public string $babysitterName,
		public ?DateTimeImmutable $dateFrom,
		public ?DateTimeImmutable $dateTo,
		public string $statusLabel,
		public string $statusColor,
		public string $invoiceStatusLabel,
		public string $invoiceStatusColor,
		public string $preinvoiceNumber,
		public string $deletedByName,
		public ?DateTimeImmutable $deletedAt,
	) {
	}
}
