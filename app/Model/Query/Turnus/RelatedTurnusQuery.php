<?php declare(strict_types=1);

namespace App\Model\Query\Turnus;

use App\Model\DTO\Turnus\RelatedTurnusRow;
use App\Model\Service\Turnus\TurnusInvoicePaymentStatusService;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\SelectWorkPositionTableMap;
use App\Model\Table\StatusFaTableMap;
use App\Model\Table\StatusTurnusTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;

/**
 * Turnuses in the detail of a person: first those without a start date, then the newest; deleted ones are left out.
 */
final readonly class RelatedTurnusQuery
{
	public function __construct(
		private Explorer $database,
		private DateService $dateService,
		private TurnusInvoicePaymentStatusService $invoicePaymentStatusService,
	) {
	}

	/**
	 * @return list<RelatedTurnusRow>
	 */
	public function findForFamily(int $familyId): array
	{
		return $this->find('t.' . TurnusTableMap::COL_FAMILY_ID, $familyId);
	}

	/**
	 * @return list<RelatedTurnusRow>
	 */
	public function findForBabysitter(int $babysitterId): array
	{
		return $this->find('t.' . TurnusTableMap::COL_BABYSITTER_ID, $babysitterId);
	}

	/**
	 * @param literal-string $ownerColumn
	 * @return list<RelatedTurnusRow>
	 */
	private function find(string $ownerColumn, int $ownerId): array
	{
		return array_map(
			$this->createRow(...),
			$this->database->query(
				'SELECT
					t.' . TurnusTableMap::COL_ID . ' AS id,
					t.' . TurnusTableMap::COL_DATE_FROM . ' AS date_from,
					t.' . TurnusTableMap::COL_DATE_TO . ' AS date_to,
					t.' . TurnusTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusTurnusTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusTurnusTableMap::COL_COLOR . ' AS status_color,
					t.' . TurnusTableMap::COL_INVOICE_STATUS . ' AS invoice_status_id,
					i.' . StatusFaTableMap::COL_STATUS . ' AS invoice_status_label,
					t.' . TurnusTableMap::COL_FAMILY_ID . ' AS family_id,
					f.' . FamilyTableMap::COL_NAME . ' AS family_name,
					f.' . FamilyTableMap::COL_SURNAME . ' AS family_surname,
					f.' . FamilyTableMap::COL_DE_PROJECT_NUMBER . ' AS family_project_number,
					f.' . FamilyTableMap::COL_STATE . ' AS family_country_id,
					f.' . FamilyTableMap::COL_DELETED . ' AS family_deleted,
					t.' . TurnusTableMap::COL_BABYSITTER_ID . ' AS babysitter_id,
					o.' . OpatrovatelkaTableMap::COL_NAME . ' AS babysitter_name,
					o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS babysitter_surname,
					w.' . SelectWorkPositionTableMap::COL_POSITION . ' AS work_position
				FROM ' . TurnusTableMap::TABLE_NAME . ' t
				LEFT JOIN ' . StatusTurnusTableMap::TABLE_NAME . ' s ON s.' . StatusTurnusTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_STATUS . '
				LEFT JOIN ' . StatusFaTableMap::TABLE_NAME . ' i ON i.' . StatusFaTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_INVOICE_STATUS . '
				LEFT JOIN ' . FamilyTableMap::TABLE_NAME . ' f ON f.' . FamilyTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_FAMILY_ID . '
				LEFT JOIN ' . OpatrovatelkaTableMap::TABLE_NAME . ' o ON o.' . OpatrovatelkaTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_BABYSITTER_ID . '
				LEFT JOIN ' . SelectWorkPositionTableMap::TABLE_NAME . ' w ON w.' . SelectWorkPositionTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_WORK_POSITION_ID . '
				WHERE ' . $ownerColumn . ' = ?
					AND t.' . TurnusTableMap::COL_DELETED . ' = 0
				ORDER BY
					CASE WHEN t.' . TurnusTableMap::COL_DATE_FROM . ' IS NULL OR t.' . TurnusTableMap::COL_DATE_FROM . " = '0000-00-00' THEN 0 ELSE 1 END ASC,
					t." . TurnusTableMap::COL_DATE_FROM . ' DESC,
					t.' . TurnusTableMap::COL_ID . ' DESC',
				$ownerId,
			)->fetchAll(),
		);
	}

	private function createRow(Row $row): RelatedTurnusRow
	{
		return new RelatedTurnusRow(
			id: (int) $row->id,
			dateFrom: $this->dateService->tryCreateFromDb((string) $row->date_from),
			dateTo: $this->dateService->tryCreateFromDb((string) $row->date_to),
			statusLabel: (string) $row->status_label,
			statusColor: (string) $row->status_color,
			familyId: (int) $row->family_id,
			familyName: trim($row->family_name . ' ' . $row->family_surname),
			familyProjectNumber: (string) $row->family_project_number,
			isFamilyDeleted: (int) $row->family_deleted === 1,
			babysitterId: (int) $row->babysitter_id,
			babysitterName: trim($row->babysitter_name . ' ' . $row->babysitter_surname),
			workPosition: (string) $row->work_position,
			invoiceStatusLabel: trim((string) $row->invoice_status_label),
			isInvoiceUnpaid: $this->invoicePaymentStatusService->isInvoiceUnpaid(
				invoiceStatusId: (int) $row->invoice_status_id,
				turnusStatusId: (int) $row->status_id,
				babysitterId: (int) $row->babysitter_id,
				familyCountryId: (int) $row->family_country_id,
			),
		);
	}
}
