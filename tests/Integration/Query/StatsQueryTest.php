<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Stats\CountryCount;
use App\Model\DTO\Stats\StatusCount;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\Stats\StatsSubject;
use App\Model\Query\Stats\StatsQuery;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusBabysitterTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class StatsQueryTest extends DatabaseTestCase
{
	public function testCountsByStatusAndCountryAndDropsZeroRows(): void
	{
		TestDatabase::insert(StatusBabysitterTableMap::TABLE_NAME, [
			StatusBabysitterTableMap::COL_ID => 2,
			StatusBabysitterTableMap::COL_STATUS => 'Bez opatrovateľky',
			StatusBabysitterTableMap::COL_COLOR => '#000000',
		]);
		$germanyId = TestDatabase::createCountry([
			CountryTableMap::COL_NAME => 'Nemecko',
			CountryTableMap::COL_IMAGE => 'de.svg',
		]);
		TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_COUNTRY => $germanyId]);
		TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'W-001',
			OpatrovatelkaTableMap::COL_TYPE => PersonType::WORKER->value,
			OpatrovatelkaTableMap::COL_COUNTRY => 1,
		]);

		$query = $this->getContainer()->getByType(StatsQuery::class);

		self::assertEquals(
			[new StatusCount(1, 'Aktívna', '#198754', 2)],
			$query->countByStatus(StatsSubject::BABYSITTER),
		);
		self::assertEquals(
			[new CountryCount(1, 'Slovensko', '', 1), new CountryCount($germanyId, 'Nemecko', 'de.svg', 1)],
			$query->countByCountry(StatsSubject::BABYSITTER),
		);
	}

	public function testDeletedFamiliesAndProjectsCount(): void
	{
		TestDatabase::createFamily();
		TestDatabase::createFamily([FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily([FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value]);

		$query = $this->getContainer()->getByType(StatsQuery::class);

		self::assertEquals([new StatusCount(1, 'Aktívna', '#198754', 3)], $query->countByStatus(StatsSubject::FAMILY));
		self::assertEquals([new CountryCount(1, 'Slovensko', '', 3)], $query->countByCountry(StatsSubject::FAMILY));
	}

	public function testEverySubjectReadsItsOwnTable(): void
	{
		TestDatabase::createPartner();
		TestDatabase::createAgency();
		TestDatabase::createAgency();

		$query = $this->getContainer()->getByType(StatsQuery::class);
		$counts = [];
		foreach (StatsSubject::cases() as $subject) {
			$counts[$subject->name] = [
				array_map(static fn (StatusCount $item): int => $item->count, $query->countByStatus($subject)),
				array_map(static fn (CountryCount $item): int => $item->count, $query->countByCountry($subject)),
			];
		}

		self::assertSame([
			'BABYSITTER' => [[], []],
			'FAMILY' => [[], []],
			'PARTNER' => [[1], [1]],
			'AGENCY' => [[2], [2]],
		], $counts);
	}
}
