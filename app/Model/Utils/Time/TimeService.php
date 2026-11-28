<?php declare(strict_types = 1);

namespace App\Model\Utils\Time;

use App\Model\DTO\Date\Time\TimeOfDay;
use DateInterval;
use DateTimeInterface;

class TimeService
{
	/**
	 * Time of day from a time input (`8:30`, `08:30`), a MySQL TIME text (`08:30:00`),
	 * the DateInterval that Nette Database makes of a MySQL TIME column, or a date-time. Seconds are dropped.
	 * Anything else, or a time outside 00:00–23:59, gives null.
	 */
	public function tryCreateTimeOfDay(mixed $value): ?TimeOfDay
	{
		if ($value instanceof DateInterval) {
			$minutes = $value->h * 60 + $value->i;

			return $value->invert === 0 && $value->y === 0 && $value->m === 0 && $value->d === 0 && $minutes < TimeOfDay::MINUTES_PER_DAY
				? new TimeOfDay($minutes)
				: null;
		}
		if ($value instanceof DateTimeInterface) {
			return new TimeOfDay((int) $value->format('G') * 60 + (int) $value->format('i'));
		}
		if (!is_string($value)) {
			return null;
		}

		if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', trim($value), $matches) !== 1) {
			return null;
		}

		return new TimeOfDay((int) $matches[1] * 60 + (int) $matches[2]);
	}
}
