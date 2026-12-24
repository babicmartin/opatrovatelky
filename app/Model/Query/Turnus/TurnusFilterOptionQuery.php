<?php declare(strict_types=1);

namespace App\Model\Query\Turnus;

use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\TurnusTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

/**
 * Items of the filters above the turnus list: only what at least one shown turnus has.
 */
final readonly class TurnusFilterOptionQuery
{
	public function __construct(
		private Explorer $database,
		private TurnusListConditionsFactory $conditionsFactory,
	) {
	}

	/**
	 * Countries of the families; the chosen country does not narrow its own filter.
	 *
	 * @return array<int, string>
	 */
	public function findCountries(TurnusListFilter $filter): array
	{
		return $this->createOptions($this->database->query(
			'SELECT DISTINCT
				c.' . CountryTableMap::COL_ID . ' AS id,
				c.' . CountryTableMap::COL_NAME . ' AS name
			FROM ' . TurnusTableMap::TABLE_NAME . ' t
			INNER JOIN ' . FamilyTableMap::TABLE_NAME . ' f ON f.' . FamilyTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_FAMILY_ID . '
			INNER JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATE . '
			WHERE ?
			ORDER BY c.' . CountryTableMap::COL_NAME . ' ASC',
			$this->conditionsFactory->create($filter->withoutCountry())->toLiteral(),
		)->fetchAll());
	}

	/**
	 * Agencies of the turnuses; the chosen agency does not narrow its own filter.
	 *
	 * @return array<int, string>
	 */
	public function findAgencies(TurnusListFilter $filter): array
	{
		return $this->createOptions($this->database->query(
			'SELECT DISTINCT
				a.' . AgencyTableMap::COL_ID . ' AS id,
				a.' . AgencyTableMap::COL_NAME . ' AS name
			FROM ' . TurnusTableMap::TABLE_NAME . ' t
			INNER JOIN ' . AgencyTableMap::TABLE_NAME . ' a ON a.' . AgencyTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_AGENCY_ID . '
			WHERE ?
			ORDER BY a.' . AgencyTableMap::COL_NAME . ' ASC',
			$this->conditionsFactory->create($filter->withoutAgency())->toLiteral(),
		)->fetchAll());
	}

	/**
	 * A row without a name could not be told apart in the filter, so it is left out.
	 *
	 * @param list<Row> $rows
	 * @return array<int, string>
	 */
	private function createOptions(array $rows): array
	{
		$options = [];
		foreach ($rows as $row) {
			$name = trim((string) $row->name);
			if ($name !== '') {
				$options[(int) $row->id] = $name;
			}
		}

		return $options;
	}
}
