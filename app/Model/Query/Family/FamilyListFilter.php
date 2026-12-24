<?php declare(strict_types=1);

namespace App\Model\Query\Family;

use App\Model\Enum\Family\FamilyType;

/**
 * Filter of the family and project list; null means the filter is not set.
 */
final readonly class FamilyListFilter
{
	public function __construct(
		public FamilyType $type,
		public ?int $countryId = null,
		public ?int $statusId = null,
		public ?int $partnerId = null,
		public ?string $firstLetter = null,
		public ?string $city = null,
		public ?int $userId = null,
	) {
	}
}
