<?php declare(strict_types=1);

namespace App\Model\Query\DeletedRecord;

use App\Model\DTO\DeletedRecord\DeletedFamilyRow;
use App\Model\DTO\DeletedRecord\DeletedTurnusRow;
use App\Model\Enum\Family\FamilyType;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\StatusFaTableMap;
use App\Model\Table\StatusTurnusTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;

/**
 * Deleted families, projects and turnuses with the user who deleted them, the last deleted first.
 * Records deleted before the change log existed have neither the user nor the time and stay at the end.
 */
final readonly class DeletedRecordQuery
{
	/**
	 * The last entry ChangeAuditLogger::logDeleted() wrote for each record of one table; the table is its only parameter.
	 * A record that was restored and deleted again has more of them.
	 */
	private const string LAST_DELETIONS = '(
			SELECT ' . ChangeLogTableMap::COL_ENTITY_ID . ' AS entity_id, MAX(' . ChangeLogTableMap::COL_ID . ') AS id
			FROM ' . ChangeLogTableMap::TABLE_NAME . '
			WHERE ' . ChangeLogTableMap::COL_ENTITY_TABLE . ' = ?
				AND ' . ChangeLogTableMap::COL_FIELD_NAME . " = 'record'
				AND JSON_UNQUOTE(JSON_EXTRACT(" . ChangeLogTableMap::COL_METADATA . ", '$.action')) = 'deleted'
			GROUP BY " . ChangeLogTableMap::COL_ENTITY_ID . '
		)';

	private const string DELETION_JOINS = '
			LEFT JOIN ' . ChangeLogTableMap::TABLE_NAME . ' l ON l.' . ChangeLogTableMap::COL_ID . ' = d.id
			LEFT JOIN ' . UserTableMap::TABLE_NAME . ' u ON u.' . UserTableMap::COL_ID . ' = l.' . ChangeLogTableMap::COL_USER_ID;

	private const string DELETION_COLUMNS = '
				l.' . ChangeLogTableMap::COL_CREATED_AT . ' AS deleted_at,
				u.' . UserTableMap::COL_NAME . ' AS deleted_by_name,
				u.' . UserTableMap::COL_SECOND_NAME . ' AS deleted_by_second_name';

	private const string LAST_DELETED_FIRST = 'l.' . ChangeLogTableMap::COL_CREATED_AT . ' IS NULL, l.' . ChangeLogTableMap::COL_CREATED_AT . ' DESC';

	public function __construct(
		private Explorer $database,
		private DateService $dateService,
	) {
	}

	/**
	 * Families and projects.
	 *
	 * @return PagedResult<DeletedFamilyRow>
	 */
	public function findFamilies(PageRequest $page): PagedResult
	{
		$totalCount = $this->database->table(FamilyTableMap::TABLE_NAME)->where(FamilyTableMap::COL_DELETED, 1)->count('*');
		$rows = $this->database->query(
			'SELECT
				f.' . FamilyTableMap::COL_ID . ' AS id,
				f.' . FamilyTableMap::COL_CLIENT_NUMBER . ' AS client_number,
				f.' . FamilyTableMap::COL_NAME . ' AS name,
				f.' . FamilyTableMap::COL_SURNAME . ' AS surname,
				f.' . FamilyTableMap::COL_TYPE . ' AS type,
				p.' . PartnerTableMap::COL_NAME . ' AS partner_name,
				s.' . StatusFamilyTableMap::COL_STATUS . ' AS status_label,
				s.' . StatusFamilyTableMap::COL_COLOR . ' AS status_color,' . self::DELETION_COLUMNS . '
			FROM ' . FamilyTableMap::TABLE_NAME . ' f
			LEFT JOIN ' . PartnerTableMap::TABLE_NAME . ' p ON p.' . PartnerTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_PARTNER_ID . '
			LEFT JOIN ' . StatusFamilyTableMap::TABLE_NAME . ' s ON s.' . StatusFamilyTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATUS . '
			LEFT JOIN ' . self::LAST_DELETIONS . ' d ON d.entity_id = f.' . FamilyTableMap::COL_ID . self::DELETION_JOINS . '
			WHERE f.' . FamilyTableMap::COL_DELETED . ' = 1
			ORDER BY ' . self::LAST_DELETED_FIRST . ', f.' . FamilyTableMap::COL_ID . ' DESC
			LIMIT ? OFFSET ?',
			FamilyTableMap::TABLE_NAME,
			$page->itemsPerPage,
			$page->getOffset($totalCount),
		)->fetchAll();

		return new PagedResult(array_map($this->createFamilyRow(...), $rows), $totalCount);
	}

	/**
	 * @return PagedResult<DeletedTurnusRow>
	 */
	public function findTurnuses(PageRequest $page): PagedResult
	{
		$totalCount = $this->database->table(TurnusTableMap::TABLE_NAME)->where(TurnusTableMap::COL_DELETED, 1)->count('*');
		$rows = $this->database->query(
			'SELECT
				t.' . TurnusTableMap::COL_ID . ' AS id,
				t.' . TurnusTableMap::COL_DATE_FROM . ' AS date_from,
				t.' . TurnusTableMap::COL_DATE_TO . ' AS date_to,
				t.' . TurnusTableMap::COL_PREINVOICE_NUMBER . ' AS preinvoice_number,
				f.' . FamilyTableMap::COL_NAME . ' AS family_name,
				f.' . FamilyTableMap::COL_SURNAME . ' AS family_surname,
				f.' . FamilyTableMap::COL_DELETED . ' AS family_deleted,
				o.' . OpatrovatelkaTableMap::COL_NAME . ' AS babysitter_name,
				o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS babysitter_surname,
				s.' . StatusTurnusTableMap::COL_STATUS . ' AS status_label,
				s.' . StatusTurnusTableMap::COL_COLOR . ' AS status_color,
				i.' . StatusFaTableMap::COL_STATUS . ' AS invoice_status_label,
				i.' . StatusFaTableMap::COL_COLOR . ' AS invoice_status_color,' . self::DELETION_COLUMNS . '
			FROM ' . TurnusTableMap::TABLE_NAME . ' t
			LEFT JOIN ' . FamilyTableMap::TABLE_NAME . ' f ON f.' . FamilyTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_FAMILY_ID . '
			LEFT JOIN ' . OpatrovatelkaTableMap::TABLE_NAME . ' o ON o.' . OpatrovatelkaTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_BABYSITTER_ID . '
			LEFT JOIN ' . StatusTurnusTableMap::TABLE_NAME . ' s ON s.' . StatusTurnusTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_STATUS . '
			LEFT JOIN ' . StatusFaTableMap::TABLE_NAME . ' i ON i.' . StatusFaTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_INVOICE_STATUS . '
			LEFT JOIN ' . self::LAST_DELETIONS . ' d ON d.entity_id = t.' . TurnusTableMap::COL_ID . self::DELETION_JOINS . '
			WHERE t.' . TurnusTableMap::COL_DELETED . ' = 1
			ORDER BY ' . self::LAST_DELETED_FIRST . ', t.' . TurnusTableMap::COL_ID . ' DESC
			LIMIT ? OFFSET ?',
			TurnusTableMap::TABLE_NAME,
			$page->itemsPerPage,
			$page->getOffset($totalCount),
		)->fetchAll();

		return new PagedResult(array_map($this->createTurnusRow(...), $rows), $totalCount);
	}

	private function createFamilyRow(Row $row): DeletedFamilyRow
	{
		return new DeletedFamilyRow(
			id: (int) $row->id,
			clientNumber: (string) $row->client_number,
			name: (string) $row->name,
			surname: (string) $row->surname,
			type: FamilyType::tryFrom((int) $row->type) ?? FamilyType::FAMILY,
			partnerName: (string) $row->partner_name,
			statusLabel: (string) $row->status_label,
			statusColor: (string) $row->status_color,
			deletedByName: trim($row->deleted_by_name . ' ' . $row->deleted_by_second_name),
			deletedAt: $this->dateService->tryCreateFromDb((string) $row->deleted_at),
		);
	}

	private function createTurnusRow(Row $row): DeletedTurnusRow
	{
		return new DeletedTurnusRow(
			id: (int) $row->id,
			familyName: trim($row->family_name . ' ' . $row->family_surname),
			isFamilyDeleted: (int) $row->family_deleted === 1,
			babysitterName: trim($row->babysitter_name . ' ' . $row->babysitter_surname),
			dateFrom: $this->dateService->tryCreateFromDb((string) $row->date_from),
			dateTo: $this->dateService->tryCreateFromDb((string) $row->date_to),
			statusLabel: (string) $row->status_label,
			statusColor: (string) $row->status_color,
			invoiceStatusLabel: (string) $row->invoice_status_label,
			invoiceStatusColor: (string) $row->invoice_status_color,
			preinvoiceNumber: (string) $row->preinvoice_number,
			deletedByName: trim($row->deleted_by_name . ' ' . $row->deleted_by_second_name),
			deletedAt: $this->dateService->tryCreateFromDb((string) $row->deleted_at),
		);
	}
}
