<?php declare(strict_types=1);

namespace App\Model\Query\Turnus;

use App\Model\DTO\Turnus\MonthlyTurnusRow;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusTurnusTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Utils\Date\DateService;
use DateTimeImmutable;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class MonthlyTurnusQuery
{
	public function __construct(
		private Explorer $database,
		private DateService $dateService,
	) {
	}

	/**
	 * Turnuses that last at least one day of the month, the newest record first.
	 * A turnus without a family is left out.
	 *
	 * @return list<MonthlyTurnusRow>
	 */
	public function find(int $year, int $month): array
	{
		$firstDay = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
		$monthPrefix = $firstDay->format('Y-m') . '%';
		$firstDate = $firstDay->format('Y-m-d');
		$lastDate = $firstDay->modify('last day of this month')->format('Y-m-d');

		return array_map(
			$this->createRow(...),
			$this->database->query(
				'SELECT
					t.' . TurnusTableMap::COL_ID . ' AS id,
					t.' . TurnusTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusTurnusTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusTurnusTableMap::COL_COLOR . ' AS status_color,
					t.' . TurnusTableMap::COL_DATE_FROM . ' AS date_from,
					t.' . TurnusTableMap::COL_DATE_TO . ' AS date_to,
					t.' . TurnusTableMap::COL_FAMILY_ID . ' AS family_id,
					f.' . FamilyTableMap::COL_NAME . ' AS family_name,
					f.' . FamilyTableMap::COL_SURNAME . ' AS family_surname,
					f.' . FamilyTableMap::COL_DELETED . ' AS family_deleted,
					c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
					t.' . TurnusTableMap::COL_BABYSITTER_ID . ' AS babysitter_id,
					o.' . OpatrovatelkaTableMap::COL_NAME . ' AS babysitter_name,
					o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS babysitter_surname,
					t.' . TurnusTableMap::COL_FEE . ' AS fee,
					t.' . TurnusTableMap::COL_TRAVEL_COSTS_ARRIVAL . ' AS travel_costs_arrival,
					t.' . TurnusTableMap::COL_TRAVEL_COSTS_DEPARTURE . ' AS travel_costs_departure,
					t.' . TurnusTableMap::COL_HOLIDAY . ' AS holiday
				FROM ' . TurnusTableMap::TABLE_NAME . ' t
				INNER JOIN ' . FamilyTableMap::TABLE_NAME . ' f ON f.' . FamilyTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_FAMILY_ID . '
				LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATE . '
				LEFT JOIN ' . OpatrovatelkaTableMap::TABLE_NAME . ' o ON o.' . OpatrovatelkaTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_BABYSITTER_ID . '
				LEFT JOIN ' . StatusTurnusTableMap::TABLE_NAME . ' s ON s.' . StatusTurnusTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_STATUS . '
				WHERE t.' . TurnusTableMap::COL_DELETED . ' = 0
					AND (
						t.' . TurnusTableMap::COL_DATE_FROM . ' LIKE ?
						OR t.' . TurnusTableMap::COL_DATE_TO . ' LIKE ?
						OR (t.' . TurnusTableMap::COL_DATE_FROM . ' < ? AND t.' . TurnusTableMap::COL_DATE_TO . ' > ?)
						OR (t.' . TurnusTableMap::COL_DATE_FROM . ' < ? AND t.' . TurnusTableMap::COL_DATE_TO . ' IS NULL)
						OR (t.' . TurnusTableMap::COL_DATE_FROM . ' < ? AND t.' . TurnusTableMap::COL_DATE_TO . " = '0000-00-00')
					)
				ORDER BY t." . TurnusTableMap::COL_ID . ' DESC',
				$monthPrefix,
				$monthPrefix,
				$firstDate,
				$lastDate,
				$firstDate,
				$firstDate,
			)->fetchAll(),
		);
	}

	private function createRow(Row $row): MonthlyTurnusRow
	{
		return new MonthlyTurnusRow(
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
			fee: (string) $row->fee,
			travelCostsArrival: (string) $row->travel_costs_arrival,
			travelCostsDeparture: (string) $row->travel_costs_departure,
			holiday: (string) $row->holiday,
		);
	}
}
