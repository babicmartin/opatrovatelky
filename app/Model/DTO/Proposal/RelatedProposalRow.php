<?php declare(strict_types=1);

namespace App\Model\DTO\Proposal;

use DateTimeImmutable;

/**
 * Proposal in the detail of a family or a project.
 */
final readonly class RelatedProposalRow
{
	public function __construct(
		public int $id,
		public string $statusLabel,
		public string $statusColor,
		public ?DateTimeImmutable $dateSent,
		public ?DateTimeImmutable $dateStart,
		public int $babysitterId,
		public string $babysitterName,
		public string $notice,
	) {
	}
}
