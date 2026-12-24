<?php declare(strict_types=1);

namespace App\Model\DTO\Country;

final readonly class CountryDetail
{
	/**
	 * @param string $image file name of the flag
	 */
	public function __construct(
		public int $id,
		public string $name,
		public string $german,
		public string $image,
	) {
	}
}
