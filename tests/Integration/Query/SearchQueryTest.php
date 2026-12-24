<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Company\CompanyListRow;
use App\Model\DTO\Search\BabysitterSearchRow;
use App\Model\DTO\Search\FamilySearchRow;
use App\Model\Enum\Search\SearchType;
use App\Model\Query\Search\SearchQuery;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class SearchQueryTest extends DatabaseTestCase
{
	public function testTermShorterThanThreeCharactersFindsNothing(): void
	{
		TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_SURNAME => 'Vyhladavana']);

		self::assertSame([], $this->query()->find(SearchType::BABYSITTER, 'ab'));
		self::assertSame([], $this->query()->find(SearchType::BABYSITTER, '   '));
	}

	public function testBabysitterRowHasNamesFromTheCodelists(): void
	{
		$agencyId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Agentura Vyhlad']);
		$babysitterId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-SEARCH',
			OpatrovatelkaTableMap::COL_NAME => 'Anna',
			OpatrovatelkaTableMap::COL_SURNAME => 'Vyhladavana',
			OpatrovatelkaTableMap::COL_POHLAVIE => 1,
			OpatrovatelkaTableMap::COL_COUNTRY => 1,
			OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId,
			OpatrovatelkaTableMap::COL_STATUS => 1,
		]);

		$rows = $this->query()->find(SearchType::BABYSITTER, 'Vyhlad');

		self::assertEquals([new BabysitterSearchRow(
			id: $babysitterId,
			clientNumber: 'B-SEARCH',
			name: 'Anna',
			surname: 'Vyhladavana',
			age: null,
			image: '',
			genderId: 1,
			genderLabel: 'Žena',
			countryId: 1,
			countryImage: '',
			agencyId: $agencyId,
			agencyName: 'Agentura Vyhlad',
			statusId: 1,
			statusLabel: 'Aktívna',
			statusColor: '#198754',
		)], $rows);
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideBabysitterColumns(): iterable
	{
		yield 'name' => [OpatrovatelkaTableMap::COL_NAME];
		yield 'surname' => [OpatrovatelkaTableMap::COL_SURNAME];
		yield 'client number' => [OpatrovatelkaTableMap::COL_CLIENT_NUMBER];
	}

	#[DataProvider('provideBabysitterColumns')]
	public function testInactiveBabysitterIsNotFoundByAnyColumn(string $column): void
	{
		TestDatabase::createBabysitter([$column => 'Vyhladavana 2', OpatrovatelkaTableMap::COL_ACTIVE => 0]);
		$activeId = TestDatabase::createBabysitter([$column => 'Vyhladavana']);

		$rows = $this->query()->find(SearchType::BABYSITTER, 'Vyhladavana');

		self::assertSame([$activeId], array_column($rows, 'id'));
	}

	public function testSearchFamiliesByNameAndByContactPerson(): void
	{
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-SRCH',
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Hladana',
			FamilyTableMap::COL_PERSON_NAME => 'Jan',
			FamilyTableMap::COL_PERSON_SURNAME => 'Kontaktova',
			FamilyTableMap::COL_PERSON_EMAIL => 'jan.kontaktova@example.test',
		]);

		$byName = $this->query()->find(SearchType::FAMILY, 'Hladana');
		$byContact = $this->query()->find(SearchType::FAMILY_CONTACT, 'Kontaktova');

		$row = new FamilySearchRow(
			id: $familyId,
			clientNumber: 'F-SRCH',
			name: 'Maria',
			surname: 'Hladana',
			countryId: 1,
			countryImage: '',
			personName: 'Jan',
			personSurname: 'Kontaktova',
			personEmail: 'jan.kontaktova@example.test',
			partnerId: 0,
			partnerName: '',
			userId: 0,
			userAcronym: '',
			userColor: '',
			statusId: 1,
			statusLabel: 'Aktívna',
			statusColor: '#198754',
		);
		self::assertEquals([$row], $byName);
		self::assertEquals([$row], $byContact);
	}

	/**
	 * @return iterable<string, array{SearchType, string}>
	 */
	public static function searchedFamilyColumns(): iterable
	{
		yield 'surname' => [SearchType::FAMILY, FamilyTableMap::COL_SURNAME];
		yield 'name' => [SearchType::FAMILY, FamilyTableMap::COL_NAME];
		yield 'client number' => [SearchType::FAMILY, FamilyTableMap::COL_CLIENT_NUMBER];
		yield 'contact name' => [SearchType::FAMILY_CONTACT, FamilyTableMap::COL_PERSON_NAME];
		yield 'contact surname' => [SearchType::FAMILY_CONTACT, FamilyTableMap::COL_PERSON_SURNAME];
	}

	/**
	 * The conditions are joined by OR, so the one on deleted records has to hold for each of them.
	 */
	#[DataProvider('searchedFamilyColumns')]
	public function testDeletedFamilyIsNotFoundByAnyColumn(SearchType $type, string $column): void
	{
		$familyId = TestDatabase::createFamily([$column => 'Hladana']);
		TestDatabase::createFamily([$column => 'Hladana 2', FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily([$column => 'Hladana 3', FamilyTableMap::COL_DELETED => 1, FamilyTableMap::COL_TYPE => 2]);

		self::assertSame([$familyId], array_column($this->query()->find($type, 'Hladana'), 'id'));
	}

	/**
	 * @return iterable<string, array{SearchType, string}>
	 */
	public static function searchedCompanyColumns(): iterable
	{
		yield 'partner name' => [SearchType::PARTNER, PartnerTableMap::COL_NAME];
		yield 'partner contact surname' => [SearchType::PARTNER, PartnerTableMap::COL_PERSON_SURNAME];
		yield 'agency name' => [SearchType::AGENCY, AgencyTableMap::COL_NAME];
		yield 'agency contact surname' => [SearchType::AGENCY, AgencyTableMap::COL_PERSON_SURNAME];
	}

	/**
	 * Neither the list nor the detail page shows an inactive partner or agency.
	 */
	#[DataProvider('searchedCompanyColumns')]
	public function testInactiveCompanyIsNotFoundByAnyColumn(SearchType $type, string $column): void
	{
		$create = $type === SearchType::PARTNER ? TestDatabase::createPartner(...) : TestDatabase::createAgency(...);
		$activeId = $create([$column => 'Hladana', PartnerTableMap::COL_ACTIVE => 1]);
		$create([$column => 'Hladana', PartnerTableMap::COL_ACTIVE => 0]);

		self::assertSame([$activeId], array_column($this->query()->find($type, 'Hladana'), 'id'));
	}

	public function testPartnersAndAgenciesAreSearchedApart(): void
	{
		$partnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner Hladany', PartnerTableMap::COL_WEB => 'partner.example.test']);
		$agencyId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Agentura Hladany', AgencyTableMap::COL_PHONE => '+421 900']);
		$createRow = static fn (int $id, string $name, string $web, string $phone): CompanyListRow => new CompanyListRow(
			id: $id,
			name: $name,
			web: $web,
			phone: $phone,
			email: '',
			countryId: 1,
			countryImage: '',
			statusId: 1,
			statusLabel: 'Aktívny',
			statusColor: '#198754',
		);

		self::assertEquals(
			[$createRow($partnerId, 'Partner Hladany', 'partner.example.test', '')],
			$this->query()->find(SearchType::PARTNER, 'Hladany'),
		);
		self::assertEquals(
			[$createRow($agencyId, 'Agentura Hladany', '', '+421 900')],
			$this->query()->find(SearchType::AGENCY, 'Hladany'),
		);
	}

	public function testWildcardsOfTheDatabaseAreSearchedForAsTheyAre(): void
	{
		$id = TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Sto_100%']);
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Stox1000']);

		self::assertSame([$id], array_column($this->query()->find(SearchType::FAMILY, 'o_100%'), 'id'));
		self::assertSame([], $this->query()->find(SearchType::FAMILY, '%%%'));
	}

	private function query(): SearchQuery
	{
		return $this->getContainer()->getByType(SearchQuery::class);
	}
}
