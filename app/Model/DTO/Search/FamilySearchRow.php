<?php declare(strict_types=1);

namespace App\Model\DTO\Search;

/**
 * Family or project found by the search, by its own name or by its contact person.
 */
final readonly class FamilySearchRow
{
	public function __construct(
		public int $id,
		public string $clientNumber,
		public string $name,
		public string $surname,
		public int $countryId,
		public string $countryImage,
		public string $personName,
		public string $personSurname,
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
