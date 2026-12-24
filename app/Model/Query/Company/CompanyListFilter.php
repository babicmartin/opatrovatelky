<?php declare(strict_types=1);

namespace App\Model\Query\Company;

/**
 * Filter of the partner list and of the agency list; null means the filter is not set.
 */
final readonly class CompanyListFilter
{
	public function __construct(
		public ?int $countryId = null,
		public ?int $statusId = null,
	) {
	}
}
