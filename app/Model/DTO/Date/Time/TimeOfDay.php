<?php declare(strict_types=1);

namespace App\Model\DTO\Date\Time;

use InvalidArgumentException;

/**
 * A time within one day (00:00–23:59), kept as minutes after midnight.
 * Created from text or a database value by DateService::tryCreateTimeOfDay().
 */
final readonly class TimeOfDay
{
	public const int MINUTES_PER_DAY = 1440;

	public function __construct(
		public int $minutes,
	) {
		if ($minutes < 0 || $minutes >= self::MINUTES_PER_DAY) {
			throw new InvalidArgumentException('Time of day must be between 00:00 and 23:59.');
		}
	}

	/**
	 * `08:30`, the format of a time input and of a MySQL TIME column.
	 */
	public function format(): string
	{
		return sprintf('%02d:%02d', intdiv($this->minutes, 60), $this->minutes % 60);
	}

	/**
	 * `8:30`, for people.
	 */
	public function formatShort(): string
	{
		return sprintf('%d:%02d', intdiv($this->minutes, 60), $this->minutes % 60);
	}

	/**
	 * Minutes from this time to the given later one; negative when $later is earlier.
	 */
	public function minutesUntil(self $later): int
	{
		return $later->minutes - $this->minutes;
	}
}
