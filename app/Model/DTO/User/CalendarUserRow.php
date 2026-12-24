<?php declare(strict_types=1);

namespace App\Model\DTO\User;

/**
 * Person who has a column in the absence calendar, with the colour and the photo as they are stored.
 */
final readonly class CalendarUserRow
{
	public function __construct(
		public int $id,
		public string $name,
		public string $color,
		public string $image,
	) {
	}
}
