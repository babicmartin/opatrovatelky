<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Turnus\UnpaidInvoiceRow;
use App\Model\DTO\Turnus\UpcomingTurnusRow;
use App\Model\Query\Turnus\UnpaidInvoiceQuery;
use App\Model\Query\Turnus\UpcomingTurnusQuery;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TurnusTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * Queries of both widgets on the home page. Which turnuses they show is covered by TurnusRenderSmokeTest.
 */
final class HomepageTurnusQueryTest extends DatabaseTestCase
{
	public function testUpcomingTurnusHasEverythingTheWidgetShows(): void
	{
		$familyId = TestDatabase::createFamily([FamilyTableMap::COL_NAME => 'Mária', FamilyTableMap::COL_SURNAME => 'Rodinná', FamilyTableMap::COL_STATE => 2]);
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_NAME => 'Anna', OpatrovatelkaTableMap::COL_SURNAME => 'Opatrovná']);
		$start = new DateTimeImmutable('today');
		$end = $start->modify('+10 days');
		$id = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_DATE_FROM => $start->format('Y-m-d'),
			TurnusTableMap::COL_DATE_TO => $end->format('Y-m-d'),
		]);
		$query = $this->getContainer()->getByType(UpcomingTurnusQuery::class);
		$expected = [new UpcomingTurnusRow(
			id: $id,
			statusLabel: 'Aktívny',
			statusColor: '#198754',
			dateFrom: $start,
			dateTo: $end,
			familyId: $familyId,
			familyName: 'Mária Rodinná',
			isFamilyDeleted: false,
			countryImage: '',
			babysitterId: $babysitterId,
			babysitterName: 'Anna Opatrovná',
			isInvoiceUnpaid: true,
		)];

		self::assertEquals($expected, $query->findStarts());
		self::assertEquals($expected, $query->findEnds());
	}

	public function testUnpaidInvoiceHasTheWholeNameAndLeavesOutADeletedTurnus(): void
	{
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_SURNAME => 'Dlhopriezviskovičová-Nová']);
		$create = static fn (int $deleted): int => TestDatabase::createTurnus([
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_INVOICE_STATUS => 1,
			TurnusTableMap::COL_WORKING_STATUS => 2,
			TurnusTableMap::COL_PREINVOICE_NUMBER => 'PF-7',
			TurnusTableMap::COL_DELETED => $deleted,
		]);
		$id = $create(0);
		$create(1);

		self::assertEquals(
			[new UnpaidInvoiceRow($id, 'Dlhopriezviskovičová-Nová', 'PF-7', 'Neuhradená', '#dc3545')],
			$this->getContainer()->getByType(UnpaidInvoiceQuery::class)->find(),
		);
	}
}
