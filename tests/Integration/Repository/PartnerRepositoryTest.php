<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Partner\PartnerDetail;
use App\Model\Repository\PartnerRepository;
use App\Model\Table\PartnerTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class PartnerRepositoryTest extends DatabaseTestCase
{
	public function testNewPartnerHasOnlyTheDefaultCountryAndCanBeOpened(): void
	{
		$id = $this->repository()->createEmptyPartner();

		self::assertEquals(
			new PartnerDetail($id, '', '', '', '', '', 1, null, '', '', '', '', '', '', '', 0, ''),
			$this->repository()->find($id),
		);
	}

	public function testFindReturnsEveryStoredValue(): void
	{
		$id = TestDatabase::createPartner([
			PartnerTableMap::COL_NAME => 'Partner',
			PartnerTableMap::COL_STREET => 'Hlavná',
			PartnerTableMap::COL_STREET_NUMBER => '12/A',
			PartnerTableMap::COL_PSC => '81101',
			PartnerTableMap::COL_CITY => 'Bratislava',
			PartnerTableMap::COL_STATE => 2,
			PartnerTableMap::COL_DATE_START => '2026-02-20',
			PartnerTableMap::COL_PERSON_SURNAME => 'Kontaktná',
			PartnerTableMap::COL_PERSON_NAME => 'Klára',
			PartnerTableMap::COL_ICO => '12345678',
			PartnerTableMap::COL_IC_DPH => 'SK12345678',
			PartnerTableMap::COL_WEB => 'partner.example.test',
			PartnerTableMap::COL_PHONE => '+421 900 111 222',
			PartnerTableMap::COL_EMAIL => 'Partner <partner@example.test>',
			PartnerTableMap::COL_STATUS => 1,
			PartnerTableMap::COL_NOTICE => 'Partner notice',
		]);

		self::assertEquals(new PartnerDetail(
			id: $id,
			name: 'Partner',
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
			web: 'partner.example.test',
			phone: '+421 900 111 222',
			email: 'Partner <partner@example.test>',
			statusId: 1,
			notice: 'Partner notice',
		), $this->repository()->find($id));
	}

	public function testFindDoesNotReturnAnInactiveOrUnknownPartner(): void
	{
		$inactiveId = TestDatabase::createPartner([PartnerTableMap::COL_ACTIVE => 0]);

		self::assertNull($this->repository()->find($inactiveId));
		self::assertNull($this->repository()->find($inactiveId + 1));
	}

	private function repository(): PartnerRepository
	{
		return $this->getContainer()->getByType(PartnerRepository::class);
	}
}
