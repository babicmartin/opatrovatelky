<?php declare(strict_types=1);

namespace App\Model\Query\Company;

use App\Model\DTO\Company\CompanyListRow;
use App\Model\Enum\Company\CompanyType;
use App\Model\Query\SqlConditions;
use App\Model\Table\CountryTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusPartnerTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

/**
 * Partners or agencies. Both tables have the same columns, so PartnerTableMap describes an agency as well.
 * Inactive ones are never returned.
 */
final readonly class CompanyListQuery
{
	private const string ORDER_NEWEST_FIRST = 'p.' . PartnerTableMap::COL_ID . ' DESC';
	private const string ORDER_NAME = 'p.' . PartnerTableMap::COL_NAME . ' ASC';

	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * The newest first, those of one country by name.
	 *
	 * @return list<CompanyListRow>
	 */
	public function find(CompanyType $type, CompanyListFilter $filter): array
	{
		return $this->fetchRows(
			$type,
			(new SqlConditions())
				->equalIfSet('p.' . PartnerTableMap::COL_STATE, $filter->countryId)
				->equalIfSet('p.' . PartnerTableMap::COL_STATUS, $filter->statusId),
			$filter->countryId === null ? self::ORDER_NEWEST_FIRST : self::ORDER_NAME,
		);
	}

	/**
	 * Those with the term in their name or in the surname of the contact person, by name.
	 *
	 * @param string $likeTerm with "%" and "_" already escaped; an empty one finds everything
	 * @return list<CompanyListRow>
	 */
	public function search(CompanyType $type, string $likeTerm): array
	{
		return $this->fetchRows(
			$type,
			(new SqlConditions())->containsIfSet(
				['p.' . PartnerTableMap::COL_NAME, 'p.' . PartnerTableMap::COL_PERSON_SURNAME],
				$likeTerm,
			),
			self::ORDER_NAME,
		);
	}

	/**
	 * @param literal-string $order
	 * @return list<CompanyListRow>
	 */
	private function fetchRows(CompanyType $type, SqlConditions $where, string $order): array
	{
		return array_map(
			static fn (Row $row): CompanyListRow => new CompanyListRow(
				id: (int) $row->id,
				name: (string) $row->name,
				web: (string) $row->web,
				phone: (string) $row->phone,
				email: (string) $row->email,
				countryId: (int) $row->country_id,
				countryImage: (string) $row->country_image,
				statusId: (int) $row->status_id,
				statusLabel: (string) $row->status_label,
				statusColor: (string) $row->status_color,
			),
			$this->database->query(
				'SELECT
					p.' . PartnerTableMap::COL_ID . ' AS id,
					p.' . PartnerTableMap::COL_NAME . ' AS name,
					p.' . PartnerTableMap::COL_WEB . ' AS web,
					p.' . PartnerTableMap::COL_PHONE . ' AS phone,
					p.' . PartnerTableMap::COL_EMAIL . ' AS email,
					p.' . PartnerTableMap::COL_STATE . ' AS country_id,
					c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
					p.' . PartnerTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusPartnerTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusPartnerTableMap::COL_COLOR . ' AS status_color
				FROM ' . $type->tableName() . ' p
				LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = p.' . PartnerTableMap::COL_STATE . '
				LEFT JOIN ' . StatusPartnerTableMap::TABLE_NAME . ' s ON s.' . StatusPartnerTableMap::COL_ID . ' = p.' . PartnerTableMap::COL_STATUS . '
				WHERE ?
				ORDER BY ' . $order,
				$where->add('p.' . PartnerTableMap::COL_ACTIVE . ' = 1')->toLiteral(),
			)->fetchAll(),
		);
	}
}
