<?php declare(strict_types=1);

namespace App\Model\DTO\MissingRegistry;

use App\Model\DTO\Date\Time\TimeOfDay;
use App\Model\Enum\MissingRegistry\MissingType;
use DateTimeImmutable;

/**
 * Values a user asks to store in a registry record. `userId` and `doctorNoteDelivered` are only requests:
 * MissingRegistryAccessPolicy decides whose record it really becomes and who may confirm the doctor's paper.
 * `doctorNoteDelivered` null means the value was not sent.
 */
final readonly class MissingRegistryInput
{
	/**
	 * @param list<MissingType> $types
	 */
	public function __construct(
		public ?int $userId,
		public ?DateTimeImmutable $dateFrom,
		public ?DateTimeImmutable $dateTo,
		public array $types,
		public string $notice,
		public ?TimeOfDay $timeFrom = null,
		public ?TimeOfDay $timeTo = null,
		public ?bool $doctorNoteDelivered = null,
	) {
	}
}
