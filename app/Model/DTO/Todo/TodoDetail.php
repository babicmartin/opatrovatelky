<?php declare(strict_types=1);

namespace App\Model\DTO\Todo;

use DateTimeImmutable;

final readonly class TodoDetail
{
	/**
	 * The names of the family and the babysitter end with the client number, '' = nobody is chosen.
	 */
	public function __construct(
		public int $id,
		public int $familyId,
		public string $familyName,
		public int $babysitterId,
		public string $babysitterName,
		public int $fromUserId,
		public int $toUser1Id,
		public int $toUser2Id,
		public ?DateTimeImmutable $dateCreated,
		public ?DateTimeImmutable $deadline,
		public string $title,
		public string $description,
		public string $answer,
		public int $statusId,
	) {
	}
}
