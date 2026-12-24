<?php declare(strict_types=1);

namespace App\Model\Query\Turnus;

use App\Model\DTO\Turnus\UpcomingTurnusRow;
use App\Model\Enum\Turnus\TurnusStatus;
use App\Model\Service\Turnus\TurnusInvoicePaymentStatusService;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusTurnusTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;

/**
 * Turnuses that start or end from today on within the next days; cancelled and deleted ones are left out.
 */
final readonly class UpcomingTurnusQuery
{
	/** The headings of the home page name this number too. */
	private const int DAYS_AHEAD = 20;

	public function __construct(
		private Explorer $database,
		private DateService $dateService,
		private TurnusInvoicePaymentStatusService $invoicePaymentStatusService,
	) {
	}

	/**
	 * @return list<UpcomingTurnusRow> the earliest start first
	 */
	public function findStarts(): array
	{
		return $this->find('t.' . TurnusTableMap::COL_DATE_FROM);
	}

	/**
	 * @return list<UpcomingTurnusRow> the earliest end first
	 */
	public function findEnds(): array
	{
		return $this->find('t.' . TurnusTableMap::COL_DATE_TO);
	}

	/**
	 * @param literal-string $dateColumn
	 * @return list<UpcomingTurnusRow>
	 */
	private function find(string $dateColumn): array
	{
		return array_map(
			$this->createRow(...),
			$this->database->query(
				'SELECT
					t.' . TurnusTableMap::COL_ID . ' AS id,
					t.' . TurnusTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusTurnusTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusTurnusTableMap::COL_COLOR . ' AS status_color,
					t.' . TurnusTableMap::COL_INVOICE_STATUS . ' AS invoice_status_id,
					t.' . TurnusTableMap::COL_DATE_FROM . ' AS date_from,
					t.' . TurnusTableMap::COL_DATE_TO . ' AS date_to,
					t.' . TurnusTableMap::COL_FAMILY_ID . ' AS family_id,
					f.' . FamilyTableMap::COL_NAME . ' AS family_name,
					f.' . FamilyTableMap::COL_SURNAME . ' AS family_surname,
					f.' . FamilyTableMap::COL_DELETED . ' AS family_deleted,
					f.' . FamilyTableMap::COL_STATE . ' AS family_country_id,
					c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
					t.' . TurnusTableMap::COL_BABYSITTER_ID . ' AS babysitter_id,
					o.' . OpatrovatelkaTableMap::COL_NAME . ' AS babysitter_name,
					o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS babysitter_surname
				FROM ' . TurnusTableMap::TABLE_NAME . ' t
				LEFT JOIN ' . FamilyTableMap::TABLE_NAME . ' f ON f.' . FamilyTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_FAMILY_ID . '
				LEFT JOIN ' . OpatrovatelkaTableMap::TABLE_NAME . ' o ON o.' . OpatrovatelkaTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_BABYSITTER_ID . '
				LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATE . '
				LEFT JOIN ' . StatusTurnusTableMap::TABLE_NAME . ' s ON s.' . StatusTurnusTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_STATUS . '
				WHERE ' . $dateColumn . ' < (NOW() + INTERVAL ? DAY)
					AND ' . $dateColumn . ' >= (NOW() - INTERVAL 1 DAY)
					AND t.' . TurnusTableMap::COL_DELETED . ' = 0
					AND t.' . TurnusTableMap::COL_STATUS . ' < ?
				ORDER BY ' . $dateColumn . ' ASC',
				self::DAYS_AHEAD,
				TurnusStatus::STORNO,
			)->fetchAll(),
		);
	}

	private function createRow(Row $row): UpcomingTurnusRow
	{
		return new UpcomingTurnusRow(
			id: (int) $row->id,
			statusLabel: (string) $row->status_label,
			statusColor: (string) $row->status_color,
			dateFrom: $this->dateService->tryCreateFromDb((string) $row->date_from),
			dateTo: $this->dateService->tryCreateFromDb((string) $row->date_to),
			familyId: (int) $row->family_id,
			familyName: trim($row->family_name . ' ' . $row->family_surname),
			isFamilyDeleted: (int) $row->family_deleted === 1,
			countryImage: (string) $row->country_image,
			babysitterId: (int) $row->babysitter_id,
			babysitterName: trim($row->babysitter_name . ' ' . $row->babysitter_surname),
			isInvoiceUnpaid: $this->invoicePaymentStatusService->isInvoiceUnpaid(
				invoiceStatusId: (int) $row->invoice_status_id,
				turnusStatusId: (int) $row->status_id,
				babysitterId: (int) $row->babysitter_id,
				familyCountryId: (int) $row->family_country_id,
			),
		);
	}
}
