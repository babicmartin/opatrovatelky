<?php declare(strict_types=1);

namespace App\Model\DTO\Company;

/**
 * Row of the partner list and of the agency list.
 */
final readonly class CompanyListRow
{
	public function __construct(
		public int $id,
		public string $name,
		public string $web,
		public string $phone,
		public string $email,
		public int $countryId,
		public string $countryImage,
		public int $statusId,
		public string $statusLabel,
		public string $statusColor,
	) {
	}
}
