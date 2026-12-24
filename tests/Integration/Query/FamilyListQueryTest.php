<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Company\RelatedPersonRow;
use App\Model\DTO\Family\FamilyLastRow;
use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\Turnus\TurnusStatus;
use App\Model\Query\Family\FamilyListQuery;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\TurnusTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class FamilyListQueryTest extends DatabaseTestCase
{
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
