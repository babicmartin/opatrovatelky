<?php declare(strict_types=1);

namespace App\Model\DTO\Family;

/**
 * Row of the family list and of the project list.
 */
final readonly class FamilyListRow
{
	public function __construct(
		public int $id,
		public string $clientNumber,
		public string $name,
		public string $surname,
		public int $countryId,
		public string $countryImage,
		public string $personEmail,
		public int $partnerId,
		public string $partnerName,
		public int $userId,
		public string $userAcronym,
		public string $userColor,
		public int $statusId,
		public string $statusLabel,
		public string $statusColor,
	) {
	}
}
