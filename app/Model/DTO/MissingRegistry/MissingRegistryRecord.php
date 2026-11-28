<?php declare(strict_types=1);

namespace App\Model\DTO\MissingRegistry;

use App\Model\DTO\Date\Time\TimeOfDay;
use App\Model\Enum\MissingRegistry\MissingType;
use DateTimeImmutable;

/**
 * One row of the absence registry.
 *
 * A one-day record may carry a time from–to (a doctor's visit in the morning); without it the record
 * takes the whole day. `doctorNoteDelivered` says whether the paper from the doctor was handed in.
 */
final readonly class MissingRegistryRecord
{
	/**
	 * @param list<MissingType> $types
	 */
	public function __construct(
		public int $id,
		public int $userId,
		public ?DateTimeImmutable $dateFrom,
		public ?DateTimeImmutable $dateTo,
		public array $types,
		public string $notice,
		public ?TimeOfDay $timeFrom = null,
		public ?TimeOfDay $timeTo = null,
		public bool $doctorNoteDelivered = false,
	) {
	}

	public function hasType(MissingType $type): bool
	{
		return in_array($type, $this->types, true);
	}

	/**
	 * Last day of the record. A missing end, or an end before the start, means a one-day record.
	 */
	public function getLastDay(): ?DateTimeImmutable
	{
		if ($this->dateFrom === null) {
			return null;
		}

		return $this->dateTo !== null && $this->dateTo >= $this->dateFrom ? $this->dateTo : $this->dateFrom;
	}

	public function covers(DateTimeImmutable $day): bool
	{
		$lastDay = $this->getLastDay();
		$key = $day->format('Y-m-d');

		return $this->dateFrom !== null
			&& $lastDay !== null
			&& $this->dateFrom->format('Y-m-d') <= $key
			&& $key <= $lastDay->format('Y-m-d');
	}

	public function hasTime(): bool
	{
		return $this->timeFrom !== null && $this->timeTo !== null;
	}

	/**
	 * Length of the time from–to in minutes; 0 for a record without a time.
	 */
	public function getMinutes(): int
	{
		return $this->timeFrom !== null && $this->timeTo !== null
			? max(0, $this->timeFrom->minutesUntil($this->timeTo))
			: 0;
	}

	/**
	 * `8:00–11:30`, or an empty string for a record without a time.
	 */
	public function getTimeLabel(): string
	{
		return $this->timeFrom !== null && $this->timeTo !== null
			? $this->timeFrom->formatShort() . '–' . $this->timeTo->formatShort()
			: '';
	}

	/**
	 * Does one of the types call for a paper from the doctor (PN, OČR, Lekár)?
	 */
	public function needsDoctorNote(): bool
	{
		return array_any($this->types, static fn (MissingType $type): bool => $type->requiresDoctorNote());
	}

	/**
	 * @return list<string>
	 */
	public function getTypeValues(): array
	{
		return array_map(static fn (MissingType $type): string => $type->value, $this->types);
	}

	public function getTypeLabel(): string
	{
		return $this->types === []
			? 'Nezaradené'
			: implode(' + ', array_map(static fn (MissingType $type): string => $type->label(), $this->types));
	}
}
