<?php declare(strict_types=1);

namespace App\Model\DTO\Babysitter;

use App\Model\Enum\Babysitter\PersonType;
use DateTimeImmutable;

/**
 * Detail of a babysitter or a worker, both share one page.
 * The hhs* values tell an unfilled answer (null) from "no" and from a zero amount.
 */
final readonly class BabysitterDetail
{
	/**
	 * @param PersonType|null $type null = an old card without a valid type, it is neither a babysitter nor a worker
	 */
	public function __construct(
		public int $id,
		public ?PersonType $type,
		public string $clientNumber,
		public string $name,
		public string $surname,
		public int $genderId,
		public int $countryId,
		public int $statusId,
		public ?DateTimeImmutable $birthday,
		public string $image,
		public int $smokerId,
		public string $height,
		public string $weight,
		public string $phone,
		public string $phone2,
		public string $email,
		public int $drivingLicenceId,
		public string $city,
		public string $street,
		public string $postalCode,
		public int $workingStatusId,
		public int $agencyId,
		public string $contactPersonName,
		public string $contactPersonPhone,
		public string $requirements,
		public string $notice,
		public int $blacklist,
		public int $firstContactUserId,
		public string $about,
		public int $allergy,
		public string $allergyDetail,
		public int $educationId,
		public int $course,
		public string $courseDetail,
		public int $readyDrive,
		public string $howLongWork,
		public string $howLongWorkGerman,
		public int $languageSkillId,
		public string $languageSkillsOther,
		public int $dailyCare,
		public int $hourlyCare,
		public string $timeScale,
		public string $workPlace,
		public string $workDescription,
		public string $generalActivities,
		public string $ratingAgency,
		public int $profilShowContact,
		public string $jobPositionInterest,
		public int $workShoes,
		public string $shoeSize,
		public string $germanTaxId,
		public int $accommodationTypeId,
		public ?DateTimeImmutable $hhsStartDate,
		public ?int $hhsNightWork,
		public ?string $hhsAdditionalNotes,
		public ?float $hhsMonthlyCosts,
		public ?float $hhsTravelCosts,
		public ?string $hhsHolidaySupplement,
		public ?string $hhsCreatedByName,
		public ?string $hhsContactPhone,
	) {
	}

	public function isBabysitter(): bool
	{
		return $this->type === PersonType::BABYSITTER;
	}

	public function isWorker(): bool
	{
		return $this->type === PersonType::WORKER;
	}
}
