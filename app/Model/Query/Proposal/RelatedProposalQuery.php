<?php declare(strict_types=1);

namespace App\Model\Query\Proposal;

use App\Model\DTO\Proposal\RelatedProposalRow;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusProposalTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;

/**
 * Proposals in the detail of a family, the newest record first; deleted ones are left out.
 */
final readonly class RelatedProposalQuery
{
	public function __construct(
		private Explorer $database,
		private DateService $dateService,
	) {
	}

	/**
	 * @return list<RelatedProposalRow>
	 */
	public function findForFamily(int $familyId): array
	{
		return array_map(
			fn (Row $row): RelatedProposalRow => new RelatedProposalRow(
				id: (int) $row->id,
				statusLabel: (string) $row->status_label,
				statusColor: (string) $row->status_color,
				dateSent: $this->dateService->tryCreateFromDb((string) $row->date_sent),
				dateStart: $this->dateService->tryCreateFromDb((string) $row->date_start),
				babysitterId: (int) $row->babysitter_id,
				babysitterName: trim($row->babysitter_name . ' ' . $row->babysitter_surname),
				notice: (string) $row->notice,
			),
			$this->database->query(
				'SELECT
					p.' . FamilyProposalTableMap::COL_ID . ' AS id,
					s.' . StatusProposalTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusProposalTableMap::COL_COLOR . ' AS status_color,
					p.' . FamilyProposalTableMap::COL_DATE_PROPOSAL_SENDED . ' AS date_sent,
					p.' . FamilyProposalTableMap::COL_DATE_STARTING_WORK . ' AS date_start,
					p.' . FamilyProposalTableMap::COL_BABYSITTER_ID . ' AS babysitter_id,
					o.' . OpatrovatelkaTableMap::COL_NAME . ' AS babysitter_name,
					o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS babysitter_surname,
					p.' . FamilyProposalTableMap::COL_NOTICE . ' AS notice
				FROM ' . FamilyProposalTableMap::TABLE_NAME . ' p
				LEFT JOIN ' . StatusProposalTableMap::TABLE_NAME . ' s ON s.' . StatusProposalTableMap::COL_ID . ' = p.' . FamilyProposalTableMap::COL_STATUS . '
				LEFT JOIN ' . OpatrovatelkaTableMap::TABLE_NAME . ' o ON o.' . OpatrovatelkaTableMap::COL_ID . ' = p.' . FamilyProposalTableMap::COL_BABYSITTER_ID . '
				WHERE p.' . FamilyProposalTableMap::COL_FAMILY_ID . ' = ?
					AND p.' . FamilyProposalTableMap::COL_DELETED . ' = 0
				ORDER BY p.' . FamilyProposalTableMap::COL_ID . ' DESC',
				$familyId,
			)->fetchAll(),
		);
	}
}
