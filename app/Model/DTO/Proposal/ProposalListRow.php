<?php declare(strict_types=1);

namespace App\Model\DTO\Proposal;

use DateTimeImmutable;

/**
 * Row of the list of all proposals.
 */
final readonly class ProposalListRow
{
	/**
	 * @param string $userColor as stored, a template prints it only through the filter colorOrEmpty
	 */
	public function __construct(
		public int $id,
		public string $statusLabel,
		public string $statusColor,
		public ?DateTimeImmutable $dateSent,
		public ?DateTimeImmutable $dateStart,
		public int $familyId,
		public string $familyName,
		public bool $isFamilyDeleted,
		public int $babysitterId,
		public string $babysitterName,
		public string $userAcronym,
		public string $userColor,
		public int $partnerId,
		public string $partnerName,
	) {
	}
}
