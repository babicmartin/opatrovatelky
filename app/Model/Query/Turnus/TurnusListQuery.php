<?php declare(strict_types=1);

namespace App\Model\Query\Turnus;

use App\Model\DTO\Turnus\TurnusListRow;
use App\Model\Enum\Turnus\TurnusListOrder;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Service\Turnus\TurnusInvoicePaymentStatusService;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusDocumentA1TableMap;
use App\Model\Table\StatusTurnusTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class TurnusListQuery
{
	public function __construct(
		private Explorer $database,
		private DateService $dateService,
		private TurnusListConditionsFactory $conditionsFactory,
		private TurnusInvoicePaymentStatusService $invoicePaymentStatusService,
	) {
	}

	/**
	 * A page past the end shows the last one.
	 *
	 * @param TurnusListOrder|null $order null = the finished ones from the latest end, everything else from the newest record
	 * @return PagedResult<TurnusListRow>
	 */
	public function find(TurnusListFilter $filter, ?TurnusListOrder $order, PageRequest $page): PagedResult
	{
		$where = $this->conditionsFactory->create($filter)->toLiteral();
		$totalCount = (int) $this->database
			->query('SELECT COUNT(*) FROM ' . TurnusTableMap::TABLE_NAME . ' t WHERE ?', $where)
			->fetchField();

		$rows = $this->database->query(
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
				o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS babysitter_surname,
				a.' . AgencyTableMap::COL_NAME . ' AS agency_name,
				u.' . UserTableMap::COL_ACRONYM . ' AS user_acronym,
				u.' . UserTableMap::COL_COLOR . ' AS user_color,
				d.' . StatusDocumentA1TableMap::COL_STATUS . ' AS status_a1_label,
				d.' . StatusDocumentA1TableMap::COL_ICON . ' AS status_a1_icon
			FROM ' . TurnusTableMap::TABLE_NAME . ' t
			LEFT JOIN ' . StatusTurnusTableMap::TABLE_NAME . ' s ON s.' . StatusTurnusTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_STATUS . '
			LEFT JOIN ' . FamilyTableMap::TABLE_NAME . ' f ON f.' . FamilyTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_FAMILY_ID . '
			LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATE . '
			LEFT JOIN ' . OpatrovatelkaTableMap::TABLE_NAME . ' o ON o.' . OpatrovatelkaTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_BABYSITTER_ID . '
			LEFT JOIN ' . AgencyTableMap::TABLE_NAME . ' a ON a.' . AgencyTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_AGENCY_ID . '
			LEFT JOIN ' . UserTableMap::TABLE_NAME . ' u ON u.' . UserTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_USER_ID . '
			LEFT JOIN ' . StatusDocumentA1TableMap::TABLE_NAME . ' d ON d.' . StatusDocumentA1TableMap::COL_ID . ' = t.' . TurnusTableMap::COL_STATUS_A1 . '
			WHERE ?
			ORDER BY ' . $this->createOrder($filter, $order) . '
			LIMIT ? OFFSET ?',
			$where,
			$page->itemsPerPage,
			$page->getOffset($totalCount),
		)->fetchAll();

		return new PagedResult(array_map($this->createRow(...), $rows), $totalCount);
	}

	/**
	 * @return literal-string
	 */
	private function createOrder(TurnusListFilter $filter, ?TurnusListOrder $order): string
	{
		$column = match ($order) {
			TurnusListOrder::DATE_FROM_ASC => 't.' . TurnusTableMap::COL_DATE_FROM . ' ASC, ',
			TurnusListOrder::DATE_TO_ASC => 't.' . TurnusTableMap::COL_DATE_TO . ' ASC, ',
			TurnusListOrder::DATE_FROM_DESC => 't.' . TurnusTableMap::COL_DATE_FROM . ' DESC, ',
			TurnusListOrder::DATE_TO_DESC => 't.' . TurnusTableMap::COL_DATE_TO . ' DESC, ',
			null => $filter->isFinished && $filter->statusId === null ? 't.' . TurnusTableMap::COL_DATE_TO . ' DESC, ' : '',
		};

		return $column . 't.' . TurnusTableMap::COL_ID . ' DESC';
	}

	private function createRow(Row $row): TurnusListRow
	{
		return new TurnusListRow(
			id: (int) $row->id,
			statusId: (int) $row->status_id,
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
			agencyName: (string) $row->agency_name,
			userAcronym: (string) $row->user_acronym,
			userColor: (string) $row->user_color,
			statusA1Label: (string) $row->status_a1_label,
			statusA1Icon: (string) $row->status_a1_icon,
			isInvoiceUnpaid: $this->invoicePaymentStatusService->isInvoiceUnpaid(
				invoiceStatusId: (int) $row->invoice_status_id,
				turnusStatusId: (int) $row->status_id,
				babysitterId: (int) $row->babysitter_id,
				familyCountryId: (int) $row->family_country_id,
			),
		);
	}
}
