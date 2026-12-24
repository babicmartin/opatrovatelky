<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Agency\AgencyDetail;
use App\Model\Table\AgencyTableMap;

class AgencyRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return AgencyTableMap::TABLE_NAME;
	}

	public function createEmptyAgency(): int
	{
		$row = $this->insert([]);

		if (!is_object($row) || !isset($row->{AgencyTableMap::COL_ID})) {
			throw new \RuntimeException('Agentúru sa nepodarilo vytvoriť.');
		}

		return (int) $row->{AgencyTableMap::COL_ID};
	}

	public function find(int $id): ?AgencyDetail
	{
		$row = $this->findAll()
			->where(AgencyTableMap::COL_ID, $id)
			->where(AgencyTableMap::COL_ACTIVE, 1)
			->fetch();

		return $row === null ? null : new AgencyDetail(
			id: (int) $row->{AgencyTableMap::COL_ID},
			name: (string) $row->{AgencyTableMap::COL_NAME},
			street: (string) $row->{AgencyTableMap::COL_STREET},
			streetNumber: (string) $row->{AgencyTableMap::COL_STREET_NUMBER},
			psc: (string) $row->{AgencyTableMap::COL_PSC},
			city: (string) $row->{AgencyTableMap::COL_CITY},
			countryId: (int) $row->{AgencyTableMap::COL_STATE},
			dateStart: $this->dateService->tryCreateFromDb((string) $row->{AgencyTableMap::COL_DATE_START}),
			personSurname: (string) $row->{AgencyTableMap::COL_PERSON_SURNAME},
			personName: (string) $row->{AgencyTableMap::COL_PERSON_NAME},
			ico: (string) $row->{AgencyTableMap::COL_ICO},
			icDph: (string) $row->{AgencyTableMap::COL_IC_DPH},
			web: (string) $row->{AgencyTableMap::COL_WEB},
			phone: (string) $row->{AgencyTableMap::COL_PHONE},
			email: (string) $row->{AgencyTableMap::COL_EMAIL},
			statusId: (int) $row->{AgencyTableMap::COL_STATUS},
			notice: (string) $row->{AgencyTableMap::COL_NOTICE},
		);
	}
}
