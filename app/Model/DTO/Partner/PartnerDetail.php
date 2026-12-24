<?php declare(strict_types=1);

namespace App\Model\DTO\Partner;

use DateTimeImmutable;

final readonly class PartnerDetail
{
	public function __construct(
		public int $id,
		public string $name,
		public string $street,
		public string $streetNumber,
		public string $psc,
		public string $city,
		public int $countryId,
		public ?DateTimeImmutable $dateStart,
		public string $personSurname,
		public string $personName,
		public string $ico,
		public string $icDph,
		public string $web,
		public string $phone,
		public string $email,
		public int $statusId,
		public string $notice,
	) {
	}
}
