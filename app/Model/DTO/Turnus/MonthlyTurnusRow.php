<?php declare(strict_types=1);

namespace App\Model\DTO\Turnus;

use DateTimeImmutable;

/**
 * Row of the monthly overview of turnuses.
 */
final readonly class MonthlyTurnusRow
{
	public function __construct(
		public int $id,
		public int $statusId,
		public string $statusLabel,
		public string $statusColor,
		public ?DateTimeImmutable $dateFrom,
		public ?DateTimeImmutable $dateTo,
		public int $familyId,
		public string $familyName,
		public bool $isFamilyDeleted,
		public string $countryImage,
		public int $babysitterId,
		public string $babysitterName,
		public string $fee,
		public string $travelCostsArrival,
		public string $travelCostsDeparture,
		public string $holiday,
	) {
	}
}
