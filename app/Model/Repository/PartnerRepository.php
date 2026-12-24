<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Partner\PartnerDetail;
use App\Model\Table\PartnerTableMap;

class PartnerRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return PartnerTableMap::TABLE_NAME;
	}

	public function createEmptyPartner(): int
	{
		$row = $this->insert([]);

		if (!is_object($row) || !isset($row->{PartnerTableMap::COL_ID})) {
			throw new \RuntimeException('Partner sa nepodarilo vytvoriť.');
		}

		return (int) $row->{PartnerTableMap::COL_ID};
	}

	public function find(int $id): ?PartnerDetail
	{
		$row = $this->findAll()
			->where(PartnerTableMap::COL_ID, $id)
			->where(PartnerTableMap::COL_ACTIVE, 1)
			->fetch();

		return $row === null ? null : new PartnerDetail(
			id: (int) $row->{PartnerTableMap::COL_ID},
			name: (string) $row->{PartnerTableMap::COL_NAME},
			street: (string) $row->{PartnerTableMap::COL_STREET},
			streetNumber: (string) $row->{PartnerTableMap::COL_STREET_NUMBER},
			psc: (string) $row->{PartnerTableMap::COL_PSC},
			city: (string) $row->{PartnerTableMap::COL_CITY},
			countryId: (int) $row->{PartnerTableMap::COL_STATE},
			dateStart: $this->dateService->tryCreateFromDb((string) $row->{PartnerTableMap::COL_DATE_START}),
			personSurname: (string) $row->{PartnerTableMap::COL_PERSON_SURNAME},
			personName: (string) $row->{PartnerTableMap::COL_PERSON_NAME},
			ico: (string) $row->{PartnerTableMap::COL_ICO},
			icDph: (string) $row->{PartnerTableMap::COL_IC_DPH},
			web: (string) $row->{PartnerTableMap::COL_WEB},
			phone: (string) $row->{PartnerTableMap::COL_PHONE},
			email: (string) $row->{PartnerTableMap::COL_EMAIL},
			statusId: (int) $row->{PartnerTableMap::COL_STATUS},
			notice: (string) $row->{PartnerTableMap::COL_NOTICE},
		);
	}
}
