<?php declare(strict_types=1);

namespace App\Model\Query\Agency;

use App\Model\DTO\Company\CompanyListRow;
use App\Model\Query\Company\CompanyListFilter;
use App\Model\Query\SqlConditions;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\StatusPartnerTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class AgencyListQuery
{
	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * Active agencies only, the newest first; a chosen country sorts them by name.
	 *
	 * @return list<CompanyListRow>
	 */
	public function find(CompanyListFilter $filter): array
	{
		$order = $filter->countryId === null
			? 'a.' . AgencyTableMap::COL_ID . ' DESC'
			: 'a.' . AgencyTableMap::COL_NAME . ' ASC';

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
					a.' . AgencyTableMap::COL_ID . ' AS id,
					a.' . AgencyTableMap::COL_NAME . ' AS name,
					a.' . AgencyTableMap::COL_WEB . ' AS web,
					a.' . AgencyTableMap::COL_PHONE . ' AS phone,
					a.' . AgencyTableMap::COL_EMAIL . ' AS email,
					a.' . AgencyTableMap::COL_STATE . ' AS country_id,
					c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
					a.' . AgencyTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusPartnerTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusPartnerTableMap::COL_COLOR . ' AS status_color
				FROM ' . AgencyTableMap::TABLE_NAME . ' a
				LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = a.' . AgencyTableMap::COL_STATE . '
				LEFT JOIN ' . StatusPartnerTableMap::TABLE_NAME . ' s ON s.' . StatusPartnerTableMap::COL_ID . ' = a.' . AgencyTableMap::COL_STATUS . '
				WHERE ?
				ORDER BY ' . $order,
				$this->createConditions($filter)->toLiteral(),
			)->fetchAll(),
		);
	}

	private function createConditions(CompanyListFilter $filter): SqlConditions
	{
		return (new SqlConditions())
			->add('a.' . AgencyTableMap::COL_ACTIVE . ' = 1')
			->equalIfSet('a.' . AgencyTableMap::COL_STATE, $filter->countryId)
			->equalIfSet('a.' . AgencyTableMap::COL_STATUS, $filter->statusId);
	}
}
