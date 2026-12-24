<?php declare(strict_types=1);

namespace App\Model\DTO\Search;

/**
 * Babysitter or worker found by the search.
 */
final readonly class BabysitterSearchRow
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
		public int $genderId,
		public string $genderLabel,
		public int $countryId,
		public string $countryImage,
		public int $agencyId,
		public string $agencyName,
		public int $statusId,
		public string $statusLabel,
		public string $statusColor,
	) {
	}
}
