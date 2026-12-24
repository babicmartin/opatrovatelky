<?php declare(strict_types=1);

namespace App\Model\Query\Proposal;

use App\Model\DTO\Proposal\ProposalListRow;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusProposalTableMap;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class ProposalListQuery
{
	private const string NOT_DELETED = 'p.' . FamilyProposalTableMap::COL_DELETED . ' = 0';

	public function __construct(
		private Explorer $database,
		private DateService $dateService,
	) {
	}

	/**
	 * Proposals for all families, the newest record first; a proposal of a deleted family stays in the list.
	 * A page past the end shows the last one.
	 *
	 * @return PagedResult<ProposalListRow>
	 */
	public function find(PageRequest $page): PagedResult
	{
		$totalCount = (int) $this->database
			->query('SELECT COUNT(*) FROM ' . FamilyProposalTableMap::TABLE_NAME . ' p WHERE ' . self::NOT_DELETED)
			->fetchField();

		$rows = $this->database->query(
			'SELECT
				p.' . FamilyProposalTableMap::COL_ID . ' AS id,
				s.' . StatusProposalTableMap::COL_STATUS . ' AS status_label,
				s.' . StatusProposalTableMap::COL_COLOR . ' AS status_color,
				p.' . FamilyProposalTableMap::COL_DATE_PROPOSAL_SENDED . ' AS date_sent,
				p.' . FamilyProposalTableMap::COL_DATE_STARTING_WORK . ' AS date_start,
				p.' . FamilyProposalTableMap::COL_FAMILY_ID . ' AS family_id,
				f.' . FamilyTableMap::COL_NAME . ' AS family_name,
				f.' . FamilyTableMap::COL_SURNAME . ' AS family_surname,
				f.' . FamilyTableMap::COL_DELETED . ' AS family_deleted,
				p.' . FamilyProposalTableMap::COL_BABYSITTER_ID . ' AS babysitter_id,
				o.' . OpatrovatelkaTableMap::COL_NAME . ' AS babysitter_name,
				o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS babysitter_surname,
				u.' . UserTableMap::COL_ACRONYM . ' AS user_acronym,
				u.' . UserTableMap::COL_COLOR . ' AS user_color,
				f.' . FamilyTableMap::COL_PARTNER_ID . ' AS partner_id,
				a.' . PartnerTableMap::COL_NAME . ' AS partner_name
			FROM ' . FamilyProposalTableMap::TABLE_NAME . ' p
			LEFT JOIN ' . StatusProposalTableMap::TABLE_NAME . ' s ON s.' . StatusProposalTableMap::COL_ID . ' = p.' . FamilyProposalTableMap::COL_STATUS . '
			LEFT JOIN ' . FamilyTableMap::TABLE_NAME . ' f ON f.' . FamilyTableMap::COL_ID . ' = p.' . FamilyProposalTableMap::COL_FAMILY_ID . '
			LEFT JOIN ' . OpatrovatelkaTableMap::TABLE_NAME . ' o ON o.' . OpatrovatelkaTableMap::COL_ID . ' = p.' . FamilyProposalTableMap::COL_BABYSITTER_ID . '
			LEFT JOIN ' . UserTableMap::TABLE_NAME . ' u ON u.' . UserTableMap::COL_ID . ' = p.' . FamilyProposalTableMap::COL_USER_CREATED . '
			LEFT JOIN ' . PartnerTableMap::TABLE_NAME . ' a ON a.' . PartnerTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_PARTNER_ID . '
			WHERE ' . self::NOT_DELETED . '
			ORDER BY p.' . FamilyProposalTableMap::COL_ID . ' DESC
			LIMIT ? OFFSET ?',
			$page->itemsPerPage,
			$page->getOffset($totalCount),
		)->fetchAll();

		return new PagedResult(array_map($this->createRow(...), $rows), $totalCount);
	}

	private function createRow(Row $row): ProposalListRow
	{
		return new ProposalListRow(
			id: (int) $row->id,
			statusLabel: (string) $row->status_label,
			statusColor: (string) $row->status_color,
			dateSent: $this->dateService->tryCreateFromDb((string) $row->date_sent),
			dateStart: $this->dateService->tryCreateFromDb((string) $row->date_start),
			familyId: (int) $row->family_id,
			familyName: trim($row->family_name . ' ' . $row->family_surname),
			isFamilyDeleted: (int) $row->family_deleted === 1,
			babysitterId: (int) $row->babysitter_id,
			babysitterName: trim($row->babysitter_name . ' ' . $row->babysitter_surname),
			userAcronym: (string) $row->user_acronym,
			userColor: (string) $row->user_color,
			partnerId: (int) $row->partner_id,
			partnerName: (string) $row->partner_name,
		);
	}
}
