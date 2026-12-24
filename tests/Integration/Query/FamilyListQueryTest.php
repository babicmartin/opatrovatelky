<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Company\RelatedPersonRow;
use App\Model\DTO\Family\FamilyLastRow;
use App\Model\DTO\Family\FamilyListRow;
use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\Turnus\TurnusStatus;
use App\Model\Query\Family\FamilyListFilter;
use App\Model\Query\Family\FamilyListQuery;
use App\Model\Query\PageRequest;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class FamilyListQueryTest extends DatabaseTestCase
{
	public function testFindReturnsTheNewestRowsOfTheTypeWithTheirCodelists(): void
	{
		$countryId = TestDatabase::createCountry([CountryTableMap::COL_IMAGE => 'de.svg']);
		$partnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner']);
		$userId = TestDatabase::createUser([UserTableMap::COL_ACRONYM => 'JS', UserTableMap::COL_COLOR => '#123456']);
		// Values missing in the codelists must not hide the row.
		$bareId = $this->createFamily('Anna', 'Bez údajov', [
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-1',
			FamilyTableMap::COL_STATE => 0,
			FamilyTableMap::COL_STATUS => 0,
		]);
		$fullId = $this->createFamily('Greta', 'Kaiser', [
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-2',
			FamilyTableMap::COL_STATE => $countryId,
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_USER_ID => $userId,
			FamilyTableMap::COL_PERSON_EMAIL => 'greta@example.test',
		]);
		$this->createFamily('Deleted', 'Family', [FamilyTableMap::COL_DELETED => 1]);
		$projectId = $this->createFamily('Some', 'Project', [FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value]);

		$query = $this->getContainer()->getByType(FamilyListQuery::class);
		$result = $query->find(new FamilyListFilter(FamilyType::FAMILY), new PageRequest(1, 10));

		self::assertSame(2, $result->totalCount);
		self::assertEquals([
			new FamilyListRow($fullId, 'F-2', 'Greta', 'Kaiser', $countryId, 'de.svg', 'greta@example.test', $partnerId, 'Partner', $userId, 'JS', '#123456', 1, 'Aktívna', '#198754'),
			new FamilyListRow($bareId, 'F-1', 'Anna', 'Bez údajov', 0, '', '', 0, '', 0, '', '', 0, '', ''),
		], $result->items);
		self::assertSame([$projectId], array_column($query->find(new FamilyListFilter(FamilyType::PROJECT), new PageRequest(1, 10))->items, 'id'));
	}

	public function testFindAppliesEachFilterToTheRowsAndToTheirCount(): void
	{
		$matchingId = $this->createFamily('Greta', 'Kaiser', [
			FamilyTableMap::COL_STATE => 2,
			FamilyTableMap::COL_STATUS => 2,
			FamilyTableMap::COL_PARTNER_ID => 3,
			FamilyTableMap::COL_USER_ID => 4,
			FamilyTableMap::COL_CITY => 'Wien',
		]);
		$otherId = $this->createFamily('Anna', 'Novak', [FamilyTableMap::COL_CITY => 'Graz']);
		$query = $this->getContainer()->getByType(FamilyListQuery::class);
		$find = static function (FamilyListFilter $filter) use ($query): array {
			$result = $query->find($filter, new PageRequest(1, 10));
			self::assertCount($result->totalCount, $result->items);

			return array_column($result->items, 'id');
		};

		foreach ([
			'country' => new FamilyListFilter(FamilyType::FAMILY, countryId: 2),
			'status' => new FamilyListFilter(FamilyType::FAMILY, statusId: 2),
			'partner' => new FamilyListFilter(FamilyType::FAMILY, partnerId: 3),
			'first letter' => new FamilyListFilter(FamilyType::FAMILY, firstLetter: 'k'),
			'city' => new FamilyListFilter(FamilyType::FAMILY, city: 'Wien'),
			'user' => new FamilyListFilter(FamilyType::FAMILY, userId: 4),
			'all' => new FamilyListFilter(FamilyType::FAMILY, 2, 2, 3, 'K', 'Wien', 4),
		] as $name => $filter) {
			self::assertSame([$matchingId], $find($filter), $name);
		}
		self::assertSame([$otherId, $matchingId], $find(new FamilyListFilter(FamilyType::FAMILY, firstLetter: '', city: '')));
		self::assertSame([$otherId], $find(new FamilyListFilter(FamilyType::FAMILY, partnerId: 0)));
		self::assertSame([], $find(new FamilyListFilter(FamilyType::FAMILY, countryId: 2, city: 'Graz')));
		self::assertSame([], $find(new FamilyListFilter(FamilyType::PROJECT, countryId: 2)));
	}

	public function testFindReturnsOnePageAndTheLastOneForAPagePastTheEnd(): void
	{
		$ids = array_map(fn (int $number): int => $this->createFamily('Maria', 'Rodina ' . $number), range(1, 5));
		$query = $this->getContainer()->getByType(FamilyListQuery::class);

		foreach ([1 => [4, 3], 2 => [2, 1], 3 => [0], 99 => [0], 0 => [4, 3]] as $page => $expected) {
			$result = $query->find(new FamilyListFilter(FamilyType::FAMILY), new PageRequest($page, 2));

			self::assertSame(5, $result->totalCount);
			self::assertSame(array_map(static fn (int $index): int => $ids[$index], $expected), array_column($result->items, 'id'), 'page ' . $page);
		}
	}

	public function testFindLastReturnsTheNewestRowsOfTheTypeWithoutDeletedOnes(): void
	{
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Najstarsia']);
		$olderId = TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Starsia']);
		// A status missing in the codelist must not hide the family.
		$newestId = TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Nova', FamilyTableMap::COL_STATUS => 0]);
		TestDatabase::createFamily([FamilyTableMap::COL_DELETED => 1]);
		$projectId = TestDatabase::createFamily([
			FamilyTableMap::COL_SURNAME => 'Projekt',
			FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value,
		]);

		$query = $this->getContainer()->getByType(FamilyListQuery::class);

		self::assertEquals([
			new FamilyLastRow($newestId, 'Maria', 'Nova', 0, '', ''),
			new FamilyLastRow($olderId, 'Maria', 'Starsia', 1, 'Aktívna', '#198754'),
		], $query->findLast(FamilyType::FAMILY, 2));
		self::assertEquals([
			new FamilyLastRow($projectId, 'Maria', 'Projekt', 1, 'Aktívna', '#198754'),
		], $query->findLast(FamilyType::PROJECT, 5));
	}

	public function testFindCitiesReturnsEachCityOfTheTypeOnceWithoutDeletedFamilies(): void
	{
		foreach (['Wien', 'Graz', 'Wien', ''] as $city) {
			TestDatabase::createFamily([FamilyTableMap::COL_CITY => $city]);
		}
		TestDatabase::createFamily([FamilyTableMap::COL_CITY => 'Linz', FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily([FamilyTableMap::COL_CITY => 'Berlin', FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value]);

		$query = $this->getContainer()->getByType(FamilyListQuery::class);

		self::assertSame(['Graz', 'Wien'], $query->findCities(FamilyType::FAMILY));
		self::assertSame(['Berlin'], $query->findCities(FamilyType::PROJECT));
	}

	public function testFindForPartnerReturnsItsFamiliesAndProjectsByNameWithoutDeletedOnes(): void
	{
		$countryId = TestDatabase::createCountry([CountryTableMap::COL_IMAGE => 'de.svg']);
		$partnerId = TestDatabase::createPartner();
		$zoraId = $this->createFamily('Zora', 'Adamova', [
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_STATE => $countryId,
		]);
		// A status missing in the codelist must not hide the family.
		$projectId = $this->createFamily('Anna', 'Zemanova', [
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value,
			FamilyTableMap::COL_STATUS => 0,
		]);
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => $partnerId, FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => TestDatabase::createPartner()]);

		$query = $this->getContainer()->getByType(FamilyListQuery::class);

		self::assertEquals([
			new RelatedPersonRow($projectId, 'Anna', 'Zemanova', 1, '', 0, '', ''),
			new RelatedPersonRow($zoraId, 'Zora', 'Adamova', $countryId, 'de.svg', 1, 'Aktívna', '#198754'),
		], $query->findForPartner($partnerId));
	}

	public function testFindForAgencyReturnsEachFamilyWithAValidTurnusOnceBySurname(): void
	{
		$agencyId = TestDatabase::createAgency();
		$annaId = $this->createFamily('Anna', 'Zemanova');
		$zoraId = $this->createFamily('Zora', 'Adamova');
		$this->createTurnus($agencyId, $annaId);
		$this->createTurnus($agencyId, $annaId, [TurnusTableMap::COL_STATUS => TurnusStatus::FINISHED]);
		// The last status before a cancelled turnus still counts.
		$this->createTurnus($agencyId, $zoraId, [TurnusTableMap::COL_STATUS => TurnusStatus::STORNO - 1]);

		$this->createTurnus($agencyId, $this->createFamily('Only', 'Cancelled'), [TurnusTableMap::COL_STATUS => TurnusStatus::STORNO]);
		$this->createTurnus($agencyId, $this->createFamily('Only', 'Deleted turnus'), [TurnusTableMap::COL_DELETED => 1]);
		$this->createTurnus($agencyId, $this->createFamily('Deleted', 'Family', [FamilyTableMap::COL_DELETED => 1]));
		$this->createTurnus(TestDatabase::createAgency(), $this->createFamily('Of another', 'Agency'));

		$query = $this->getContainer()->getByType(FamilyListQuery::class);

		self::assertEquals([
			new RelatedPersonRow($zoraId, 'Zora', 'Adamova', 1, '', 1, 'Aktívna', '#198754'),
			new RelatedPersonRow($annaId, 'Anna', 'Zemanova', 1, '', 1, 'Aktívna', '#198754'),
		], $query->findForAgency($agencyId));
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createFamily(string $name, string $surname, array $overrides = []): int
	{
		return TestDatabase::createFamily($overrides + [FamilyTableMap::COL_NAME => $name, FamilyTableMap::COL_SURNAME => $surname]);
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createTurnus(int $agencyId, int $familyId, array $overrides = []): void
	{
		TestDatabase::createTurnus($overrides + [TurnusTableMap::COL_AGENCY_ID => $agencyId, TurnusTableMap::COL_FAMILY_ID => $familyId]);
	}
}
