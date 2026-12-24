<?php declare(strict_types=1);

namespace App\Model\DTO\Turnus;

use DateTimeImmutable;

/**
 * Turnus that starts or ends soon, on the home page.
 */
final readonly class UpcomingTurnusRow
{
	public function __construct(
		public int $id,
		public string $statusLabel,
		public string $statusColor,
		public ?DateTimeImmutable $dateFrom,
		public ?DateTimeImmutable $dateTo,
		public int $familyId,
		public string $familyName,
		public bool $isFamilyDeleted,
		public string $countryImage,
		public int $babysitterId,
		public string $babysitterName,
		public bool $isInvoiceUnpaid,
	) {
	}
}
