<?php declare(strict_types=1);

namespace App\Model\DTO\Proposal;

use DateTimeImmutable;

final readonly class ProposalDetail
{
	public function __construct(
		public int $id,
		public int $familyId,
		public int $babysitterId,
		public int $statusId,
		public ?DateTimeImmutable $dateSent,
		public ?DateTimeImmutable $dateStart,
		public string $notice,
	) {
	}
}
