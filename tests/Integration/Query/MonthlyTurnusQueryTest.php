<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Turnus\MonthlyTurnusRow;
use App\Model\Query\Turnus\MonthlyTurnusQuery;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TurnusTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class MonthlyTurnusQueryTest extends DatabaseTestCase
{
	public function testRowHasEverythingTheOverviewShows(): void
	{
		$this->getDatabase()->table(CountryTableMap::TABLE_NAME)->get(2)?->update([CountryTableMap::COL_IMAGE => 'de.svg']);
		$familyId = $this->createFamily(2, [FamilyTableMap::COL_DELETED => 1]);
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_NAME => 'Anna', OpatrovatelkaTableMap::COL_SURNAME => 'Mesačná']);
		$id = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_DATE_FROM => '2026-05-20',
			TurnusTableMap::COL_DATE_TO => null,
			TurnusTableMap::COL_FEE => 1200.5,
			TurnusTableMap::COL_TRAVEL_COSTS_ARRIVAL => 15.0,
			TurnusTableMap::COL_TRAVEL_COSTS_DEPARTURE => 20.0,
			TurnusTableMap::COL_HOLIDAY => 2.0,
		]);

		self::assertEquals([
			new MonthlyTurnusRow(
				id: $id,
				statusId: 1,
				statusLabel: 'Aktívny',
				statusColor: '#198754',
				dateFrom: new DateTimeImmutable('2026-05-20'),
				dateTo: null,
				familyId: $familyId,
				familyName: 'Mária Mesačná',
				isFamilyDeleted: true,
				countryImage: 'de.svg',
				babysitterId: $babysitterId,
				babysitterName: 'Anna Mesačná',
				fee: '1200.5',
				travelCostsArrival: '15',
				travelCostsDeparture: '20',
				holiday: '2',
			),
		], $this->query()->find(2026, 6));
	}

	public function testTurnusesOfTheMonthOfFamiliesFromEveryCountry(): void
	{
		$create = static fn (int $familyId, string $from, ?string $to): int => TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_DATE_FROM => $from,
			TurnusTableMap::COL_DATE_TO => $to,
		]);
		$february = $create($this->createFamily(2), '2028-02-29', '2028-03-15');
		$march = $create($this->createFamily(3), '2028-03-01', '2028-03-31');
		$withoutCountry = $create($this->createFamily(0), '2028-02-01', '2028-02-10');
		$create(0, '2028-02-01', '2028-02-10');
		$ids = fn (int $month): array => array_map(static fn (MonthlyTurnusRow $row): int => $row->id, $this->query()->find(2028, $month));

		self::assertSame([], $ids(1));
		self::assertSame([$withoutCountry, $february], $ids(2));
		self::assertSame([$march, $february], $ids(3));
		self::assertSame([], $ids(4));
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createFamily(int $countryId, array $values = []): int
	{
		return TestDatabase::createFamily($values + [
			FamilyTableMap::COL_NAME => 'Mária',
			FamilyTableMap::COL_SURNAME => 'Mesačná',
			FamilyTableMap::COL_STATE => $countryId,
		]);
	}

	private function query(): MonthlyTurnusQuery
	{
		return $this->getContainer()->getByType(MonthlyTurnusQuery::class);
	}
}
