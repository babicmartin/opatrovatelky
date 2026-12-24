<?php declare(strict_types=1);

namespace App\Model\DTO\Company;

/**
 * Family or babysitter shown in the detail of a partner or an agency.
 */
final readonly class RelatedPersonRow
{
	public function __construct(
		public int $id,
		public string $name,
		public string $surname,
		public int $countryId,
		public string $countryImage,
		public int $statusId,
		public string $statusLabel,
		public string $statusColor,
	) {
	}
}
