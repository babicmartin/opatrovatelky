<?php declare(strict_types=1);

namespace App\Model\DTO\Todo;

use DateTimeImmutable;

/**
 * Row of the list of open or closed tasks.
 */
final readonly class TodoListRow
{
	/**
	 * The colours of the users are as stored, a template prints them only through the filter colorOrEmpty.
	 */
	public function __construct(
		public int $id,
		public string $title,
		public int $familyId,
		public string $familySurname,
		public string $familyClientNumber,
		public bool $isFamilyDeleted,
		public int $babysitterId,
		public string $babysitterSurname,
		public string $babysitterClientNumber,
		public string $fromUserAcronym,
		public string $fromUserColor,
		public int $toUser1Id,
		public string $toUser1Acronym,
		public string $toUser1Color,
		public int $toUser2Id,
		public string $toUser2Acronym,
		public string $toUser2Color,
		public ?DateTimeImmutable $dateCreated,
		public ?DateTimeImmutable $deadline,
		public int $statusId,
		public string $statusLabel,
		public string $statusColor,
	) {
	}
}
