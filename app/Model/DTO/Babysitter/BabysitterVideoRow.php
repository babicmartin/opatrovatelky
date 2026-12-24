<?php declare(strict_types=1);

namespace App\Model\DTO\Babysitter;

use DateTimeImmutable;

final readonly class BabysitterVideoRow
{
	/**
	 * @param string $userName who uploaded it
	 * @param string $userColor as stored in the profile, a template prints it only through the filter colorOrEmpty
	 */
	public function __construct(
		public int $id,
		public VideoFile $file,
		public ?DateTimeImmutable $uploadedAt,
		public string $userName,
		public string $userAcronym,
		public string $userColor,
	) {
	}
}
