<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Turnus\TurnusListRow;
use App\Model\Enum\Turnus\TurnusListOrder;
use App\Model\Enum\Turnus\TurnusStatus;
use App\Model\Query\PageRequest;
use App\Model\Query\Turnus\TurnusListFilter;
use App\Model\Query\Turnus\TurnusListQuery;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusDocumentA1TableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * Filters, orders and pages as the user sees them are covered by TurnusRenderSmokeTest.
 */
final class TurnusListQueryTest extends DatabaseTestCase
{
	public function testRowHasEverythingTheListShows(): void
	{
		$this->getDatabase()->table(CountryTableMap::TABLE_NAME)->get(2)?->update([CountryTableMap::COL_IMAGE => 'de.svg']);
		$this->getDatabase()->table(StatusDocumentA1TableMap::TABLE_NAME)->get(1)?->update([StatusDocumentA1TableMap::COL_ICON => 'checkmark']);
		$agencyId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Agentúra']);
		$userId = TestDatabase::createUser([UserTableMap::COL_ACRONYM => 'RI', UserTableMap::COL_COLOR => 'red;zoom:9']);
		$familyId = TestDatabase::createFamily([FamilyTableMap::COL_NAME => 'Mária', FamilyTableMap::COL_SURNAME => 'Rodinná', FamilyTableMap::COL_STATE => 2]);
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_NAME => null, OpatrovatelkaTableMap::COL_SURNAME => 'Opatrovná']);
		$fullId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_AGENCY_ID => $agencyId,
			TurnusTableMap::COL_USER_ID => $userId,
			TurnusTableMap::COL_STATUS_A1 => 1,
			TurnusTableMap::COL_DATE_FROM => '2026-01-05',
			TurnusTableMap::COL_DATE_TO => '2026-02-06',
		]);
		$bareId = TestDatabase::createTurnus([
			TurnusTableMap::COL_STATUS => 0,
			TurnusTableMap::COL_DATE_FROM => null,
			TurnusTableMap::COL_DATE_TO => null,
		]);

		$result = $this->query()->find(new TurnusListFilter(), null, new PageRequest(1, 10));

		self::assertSame(2, $result->totalCount);
		self::assertEquals([
			new TurnusListRow($bareId, 0, '', '', null, null, 0, '', false, '', 0, '', '', '', '', '', '', false),
			new TurnusListRow(
				id: $fullId,
				statusId: 1,
				statusLabel: 'Aktívny',
				statusColor: '#198754',
				dateFrom: new DateTimeImmutable('2026-01-05'),
				dateTo: new DateTimeImmutable('2026-02-06'),
				familyId: $familyId,
				familyName: 'Mária Rodinná',
				isFamilyDeleted: false,
				countryImage: 'de.svg',
				babysitterId: $babysitterId,
				babysitterName: 'Opatrovná',
				agencyName: 'Agentúra',
				userAcronym: 'RI',
				userColor: 'red;zoom:9',
				statusA1Label: 'Vybavené',
				statusA1Icon: 'checkmark',
				isInvoiceUnpaid: true,
			),
		], $result->items);
	}

	public function testPagePastTheEndIsTheLastOneAndTheCountIsOfAllPages(): void
	{
		$ids = [];
		foreach (['2026-01-03', '2026-01-01', '2026-01-02'] as $day) {
			$ids[] = TestDatabase::createTurnus([TurnusTableMap::COL_STATUS => TurnusStatus::FINISHED, TurnusTableMap::COL_DATE_TO => $day]);
		}
		TestDatabase::createTurnus();
		$find = function (?TurnusListOrder $order, int $page): array {
			$result = $this->query()->find(new TurnusListFilter(isFinished: true, isSortedByDate: $order !== null), $order, new PageRequest($page, 2));
			self::assertSame(3, $result->totalCount);

			return array_map(static fn (TurnusListRow $row): int => $row->id, $result->items);
		};

		self::assertSame([$ids[0], $ids[2]], $find(null, 1));
		self::assertSame([$ids[1]], $find(null, 2));
		self::assertSame([$ids[1]], $find(null, 99));
		self::assertSame([$ids[1], $ids[2]], $find(TurnusListOrder::DATE_TO_ASC, 1));
		self::assertSame([$ids[1]], $find(TurnusListOrder::DATE_TO_DESC, 2));
	}

	private function query(): TurnusListQuery
	{
		return $this->getContainer()->getByType(TurnusListQuery::class);
	}
}
