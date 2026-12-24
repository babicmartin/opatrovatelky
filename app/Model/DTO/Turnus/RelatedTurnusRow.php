<?php declare(strict_types=1);

namespace App\Model\DTO\Turnus;

use DateTimeImmutable;

/**
 * Turnus in the detail of a family, a project or a babysitter.
 */
final readonly class RelatedTurnusRow
{
	public function __construct(
		public int $id,
		public ?DateTimeImmutable $dateFrom,
		public ?DateTimeImmutable $dateTo,
		public string $statusLabel,
		public string $statusColor,
		public int $familyId,
		public string $familyName,
		public string $familyProjectNumber,
		public bool $isFamilyDeleted,
		public int $babysitterId,
		public string $babysitterName,
		public string $workPosition,
		public string $invoiceStatusLabel,
		public bool $isInvoiceUnpaid,
	) {
	}
}
