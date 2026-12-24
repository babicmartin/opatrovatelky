<?php declare(strict_types=1);

namespace App\Model\Query\Partner;

use App\Model\DTO\Company\CompanyListRow;
use App\Model\Query\Company\CompanyListFilter;
use App\Model\Query\SqlConditions;
use App\Model\Table\CountryTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusPartnerTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class PartnerListQuery
{
	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * Active partners only, the newest first; a chosen country sorts them by name.
	 *
	 * @return list<CompanyListRow>
	 */
	public function find(CompanyListFilter $filter): array
	{
		$order = $filter->countryId === null
			? 'p.' . PartnerTableMap::COL_ID . ' DESC'
			: 'p.' . PartnerTableMap::COL_NAME . ' ASC';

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
				FROM ' . PartnerTableMap::TABLE_NAME . ' p
				LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = p.' . PartnerTableMap::COL_STATE . '
				LEFT JOIN ' . StatusPartnerTableMap::TABLE_NAME . ' s ON s.' . StatusPartnerTableMap::COL_ID . ' = p.' . PartnerTableMap::COL_STATUS . '
				WHERE ?
				ORDER BY ' . $order,
				$this->createConditions($filter)->toLiteral(),
			)->fetchAll(),
		);
	}

	private function createConditions(CompanyListFilter $filter): SqlConditions
	{
		return (new SqlConditions())
			->add('p.' . PartnerTableMap::COL_ACTIVE . ' = 1')
			->equalIfSet('p.' . PartnerTableMap::COL_STATE, $filter->countryId)
			->equalIfSet('p.' . PartnerTableMap::COL_STATUS, $filter->statusId);
	}
}
