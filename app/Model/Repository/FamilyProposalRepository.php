<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Proposal\ProposalDetail;
use App\Model\Table\FamilyProposalTableMap;
use Nette\Database\Table\ActiveRow;

class FamilyProposalRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return FamilyProposalTableMap::TABLE_NAME;
	}

	/**
	 * Detail of a proposal; a deleted one is not found.
	 */
	public function find(int $id): ?ProposalDetail
	{
		$row = $this->findAll()
			->where(FamilyProposalTableMap::COL_ID, $id)
			->where(FamilyProposalTableMap::COL_DELETED, 0)
			->fetch();

		return $row === null ? null : new ProposalDetail(
			id: (int) $row->{FamilyProposalTableMap::COL_ID},
			familyId: (int) $row->{FamilyProposalTableMap::COL_FAMILY_ID},
			babysitterId: (int) $row->{FamilyProposalTableMap::COL_BABYSITTER_ID},
			statusId: (int) $row->{FamilyProposalTableMap::COL_STATUS},
			dateSent: $this->dateService->tryCreateFromDb((string) $row->{FamilyProposalTableMap::COL_DATE_PROPOSAL_SENDED}),
			dateStart: $this->dateService->tryCreateFromDb((string) $row->{FamilyProposalTableMap::COL_DATE_STARTING_WORK}),
			notice: (string) $row->{FamilyProposalTableMap::COL_NOTICE},
		);
	}

	public function createForFamily(int $familyId, int $userId): int
	{
		$row = $this->insert([
			FamilyProposalTableMap::COL_FAMILY_ID => $familyId,
			FamilyProposalTableMap::COL_DATE_CREATED => date('Y-m-d'),
			FamilyProposalTableMap::COL_USER_CREATED => $userId,
		]);

		if (!$row instanceof ActiveRow) {
			throw new \RuntimeException('Proposal row was not created.');
		}

		return (int) $row->{FamilyProposalTableMap::COL_ID};
	}
}
