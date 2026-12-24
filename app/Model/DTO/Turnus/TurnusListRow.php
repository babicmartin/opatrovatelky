<?php declare(strict_types=1);

namespace App\Model\DTO\Turnus;

use DateTimeImmutable;

/**
 * Row of the turnus list.
 */
final readonly class TurnusListRow
{
	/**
	 * @param string $userColor as stored in the profile, a template prints it only through the filter colorOrEmpty
	 */
	public function __construct(
		public int $id,
		public int $statusId,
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
		public string $agencyName,
		public string $userAcronym,
		public string $userColor,
		public string $statusA1Label,
		public string $statusA1Icon,
		public bool $isInvoiceUnpaid,
	) {
	}
}
