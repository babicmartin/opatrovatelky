<?php declare(strict_types=1);

namespace App\Model\DTO\Babysitter;

/**
 * Row of the babysitter list and of the worker list.
 */
final readonly class BabysitterListRow
{
	/**
	 * @param int|null $age null = the date of birth is not filled in
	 * @param string $image file name of the photo, the path is found by BabysitterPhotoFinder
	 */
	public function __construct(
		public int $id,
		public string $clientNumber,
		public string $name,
		public string $surname,
		public ?int $age,
		public string $image,
		public string $genderLabel,
		public string $countryImage,
		public string $agencyName,
		public string $statusLabel,
		public string $statusColor,
	) {
	}
}
