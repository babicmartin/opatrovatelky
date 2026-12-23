<?php declare(strict_types=1);

namespace App\Model\Query\Stats;

use App\Model\DTO\Stats\CountryCount;
use App\Model\DTO\Stats\StatusCount;
use App\Model\Query\SqlConditions;
use App\Model\Table\CountryTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

/**
 * Counts the rows of a table by status or by country, each with a single query.
 * A status or a country without a row is left out, the order is the ID of the codelist.
 */
final readonly class LookupCountQuery
{
	// sn_status_babysitters, sn_status_families and sn_status_partners have the same columns.
	private const string STATUS_ID = 'id';
	private const string STATUS_TITLE = 'status';
	private const string STATUS_COLOR = 'color';

	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * @param literal-string $statusTable
	 * @param literal-string $table
	 * @param literal-string $statusColumn
	 * @param SqlConditions $conditions which rows count; the counted table has the alias `t`
	 * @return list<StatusCount>
	 */
	public function countByStatus(
		string $statusTable,
		string $table,
		string $statusColumn,
		SqlConditions $conditions = new SqlConditions(),
	): array {
		return array_map(
			static fn (Row $row): StatusCount => new StatusCount(
				(int) $row->id,
				(string) $row->title,
				(string) $row->color,
				(int) $row->total,
			),
			$this->database->query(
				'SELECT
					s.' . self::STATUS_ID . ' AS id,
					s.' . self::STATUS_TITLE . ' AS title,
					s.' . self::STATUS_COLOR . ' AS color,
					COUNT(*) AS total
				FROM ' . $statusTable . ' s
				INNER JOIN ' . $table . ' t ON t.' . $statusColumn . ' = s.' . self::STATUS_ID . '
				WHERE ?
				GROUP BY s.' . self::STATUS_ID . ', s.' . self::STATUS_TITLE . ', s.' . self::STATUS_COLOR . '
				ORDER BY s.' . self::STATUS_ID . ' ASC',
				$conditions->toLiteral(),
			)->fetchAll(),
		);
	}

	/**
	 * @param literal-string $table
	 * @param literal-string $countryColumn
	 * @param SqlConditions $conditions which rows count; the counted table has the alias `t`
	 * @return list<CountryCount>
	 */
	public function countByCountry(
		string $table,
		string $countryColumn,
		SqlConditions $conditions = new SqlConditions(),
	): array {
		return array_map(
			static fn (Row $row): CountryCount => new CountryCount(
				(int) $row->id,
				(string) $row->title,
				(string) $row->image,
				(int) $row->total,
			),
			$this->database->query(
				'SELECT
					c.' . CountryTableMap::COL_ID . ' AS id,
					c.' . CountryTableMap::COL_NAME . ' AS title,
					c.' . CountryTableMap::COL_IMAGE . ' AS image,
					COUNT(*) AS total
				FROM ' . CountryTableMap::TABLE_NAME . ' c
				INNER JOIN ' . $table . ' t ON t.' . $countryColumn . ' = c.' . CountryTableMap::COL_ID . '
				WHERE ?
				GROUP BY c.' . CountryTableMap::COL_ID . ', c.' . CountryTableMap::COL_NAME . ', c.' . CountryTableMap::COL_IMAGE . '
				ORDER BY c.' . CountryTableMap::COL_ID . ' ASC',
				$conditions->toLiteral(),
			)->fetchAll(),
		);
	}
}
