<?php declare(strict_types=1);

namespace App\Model\Query\Babysitter;

use App\Model\Enum\Babysitter\PersonType;

/**
 * Filter of the babysitter and worker list; null means the filter is not set, zero finds rows without the value.
 */
final readonly class BabysitterListFilter
{
	public function __construct(
		public PersonType $type,
		public ?int $countryId = null,
		public ?int $languageSkillId = null,
		public ?int $workingStatusId = null,
		public ?int $genderId = null,
		public ?int $drivingLicenceId = null,
		public ?int $smokerId = null,
		public ?int $agencyId = null,
		public ?int $statusId = null,
		public ?string $firstLetter = null,
	) {
	}
}
