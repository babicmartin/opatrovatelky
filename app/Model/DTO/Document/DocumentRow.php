<?php declare(strict_types=1);

namespace App\Model\DTO\Document;

use DateTimeImmutable;

/**
 * Document of a babysitter, a family, a partner, an agency or a turnus.
 */
final readonly class DocumentRow
{
	/**
	 * @param string $name file name on the disk
	 * @param string $type name of the icon
	 * @param string $userAcronym who uploaded it
	 * @param string $userColor as stored in the profile, a template prints it only through the filter colorOrEmpty
	 */
	public function __construct(
		public int $id,
		public string $name,
		public string $type,
		public ?DateTimeImmutable $uploadedAt,
		public string $notice,
		public ?DateTimeImmutable $validFrom,
		public ?DateTimeImmutable $validTo,
		public int $statusId,
		public string $userAcronym,
		public string $userColor,
	) {
	}
}
