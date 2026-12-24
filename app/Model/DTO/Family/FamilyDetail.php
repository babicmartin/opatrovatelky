<?php declare(strict_types=1);

namespace App\Model\DTO\Family;

use App\Model\Enum\Family\FamilyType;
use DateTimeImmutable;

/**
 * Detail of a family or a project, both share one page.
 */
final readonly class FamilyDetail
{
	public function __construct(
		public int $id,
		public FamilyType $type,
		public string $clientNumber,
		public string $name,
		public string $surname,
		public string $street,
		public string $streetNumber,
		public string $psc,
		public string $city,
		public int $countryId,
		public string $phone,
		public ?DateTimeImmutable $dateStart,
		public ?DateTimeImmutable $dateTo,
		public int $statusId,
		public string $personName,
		public string $personSurname,
		public string $personPhone,
		public string $personEmail,
		public string $patientPhone,
		public string $notice,
		public string $billing,
		public int $partnerId,
		public int $userId,
		public int $acquiredByUserId,
		public int $orderStatusId,
		public int $contractStatusId,
		public string $companyName,
		public string $employer,
		public string $accommodationAddress,
		public string $deProjectNumber,
		public string $projectDescription,
		public string $projectPositions,
		public string $projectAvailablePositions,
		public int $workStatusStaffId,
	) {
	}

	public function isProject(): bool
	{
		return $this->type === FamilyType::PROJECT;
	}
}
