<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Agency\AgencyDetail;
use App\Model\Repository\AgencyRepository;
use App\Model\Table\AgencyTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class AgencyRepositoryTest extends DatabaseTestCase
{
	public function testNewAgencyHasOnlyTheDefaultCountryAndCanBeOpened(): void
	{
		$id = $this->repository()->createEmptyAgency();

		self::assertEquals(
			new AgencyDetail($id, '', '', '', '', '', 1, null, '', '', '', '', '', '', '', 0, ''),
			$this->repository()->find($id),
		);
	}

	public function testFindReturnsEveryStoredValue(): void
	{
		$id = TestDatabase::createAgency([
			AgencyTableMap::COL_NAME => 'Agency',
			AgencyTableMap::COL_STREET => 'Hlavná',
			AgencyTableMap::COL_STREET_NUMBER => '12/A',
			AgencyTableMap::COL_PSC => '81101',
			AgencyTableMap::COL_CITY => 'Bratislava',
			AgencyTableMap::COL_STATE => 2,
			AgencyTableMap::COL_DATE_START => '2026-02-20',
			AgencyTableMap::COL_PERSON_SURNAME => 'Kontaktná',
			AgencyTableMap::COL_PERSON_NAME => 'Klára',
			AgencyTableMap::COL_ICO => '12345678',
			AgencyTableMap::COL_IC_DPH => 'SK12345678',
			AgencyTableMap::COL_WEB => 'agency.example.test',
			AgencyTableMap::COL_PHONE => '+421 900 111 222',
			AgencyTableMap::COL_EMAIL => 'Agency <agency@example.test>',
			AgencyTableMap::COL_STATUS => 1,
			AgencyTableMap::COL_NOTICE => 'Agency notice',
		]);

		self::assertEquals(new AgencyDetail(
			id: $id,
			name: 'Agency',
			street: 'Hlavná',
			streetNumber: '12/A',
			psc: '81101',
			city: 'Bratislava',
			countryId: 2,
			dateStart: new DateTimeImmutable('2026-02-20'),
			personSurname: 'Kontaktná',
			personName: 'Klára',
			ico: '12345678',
			icDph: 'SK12345678',
			web: 'agency.example.test',
			phone: '+421 900 111 222',
			email: 'Agency <agency@example.test>',
			statusId: 1,
			notice: 'Agency notice',
		), $this->repository()->find($id));
	}

	public function testFindDoesNotReturnAnInactiveOrUnknownAgency(): void
	{
		$inactiveId = TestDatabase::createAgency([AgencyTableMap::COL_ACTIVE => 0]);

		self::assertNull($this->repository()->find($inactiveId));
		self::assertNull($this->repository()->find($inactiveId + 1));
	}

	private function repository(): AgencyRepository
	{
		return $this->getContainer()->getByType(AgencyRepository::class);
	}
}
