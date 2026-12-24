<?php declare(strict_types=1);

namespace App\Model\Query\Babysitter;

use App\Model\DTO\Company\RelatedPersonRow;
use App\Model\Table\CountryTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusBabysitterTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class BabysitterListQuery
{
	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * Everyone the agency has, workers included, sorted by name.
	 *
	 * @return list<RelatedPersonRow>
	 */
	public function findForAgency(int $agencyId): array
	{
		return array_map(
			static fn (Row $row): RelatedPersonRow => new RelatedPersonRow(
				id: (int) $row->id,
				name: (string) $row->name,
				surname: (string) $row->surname,
				countryId: (int) $row->country_id,
				countryImage: (string) $row->country_image,
				statusId: (int) $row->status_id,
				statusLabel: (string) $row->status_label,
				statusColor: (string) $row->status_color,
			),
			$this->database->query(
				'SELECT
					o.' . OpatrovatelkaTableMap::COL_ID . ' AS id,
					o.' . OpatrovatelkaTableMap::COL_NAME . ' AS name,
					o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS surname,
					o.' . OpatrovatelkaTableMap::COL_COUNTRY . ' AS country_id,
					c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
					o.' . OpatrovatelkaTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusBabysitterTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusBabysitterTableMap::COL_COLOR . ' AS status_color
				FROM ' . OpatrovatelkaTableMap::TABLE_NAME . ' o
				LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_COUNTRY . '
				LEFT JOIN ' . StatusBabysitterTableMap::TABLE_NAME . ' s ON s.' . StatusBabysitterTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_STATUS . '
				WHERE o.' . OpatrovatelkaTableMap::COL_AGENCY_ID . ' = ?
				ORDER BY o.' . OpatrovatelkaTableMap::COL_NAME . ' ASC',
				$agencyId,
			)->fetchAll(),
		);
	}
}
