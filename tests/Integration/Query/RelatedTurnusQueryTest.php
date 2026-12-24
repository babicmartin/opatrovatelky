<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Turnus\RelatedTurnusRow;
use App\Model\Query\Turnus\RelatedTurnusQuery;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TurnusTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class RelatedTurnusQueryTest extends DatabaseTestCase
{
	private const int Germany = 2;

	public function testFindForFamilyReturnsTheWholeTurnus(): void
	{
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Turnusova',
			FamilyTableMap::COL_STATE => self::Germany,
			FamilyTableMap::COL_DE_PROJECT_NUMBER => 'DE-TURNUS',
		]);
		$babysitterId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_NAME => 'Anna',
			OpatrovatelkaTableMap::COL_SURNAME => 'Care',
		]);
		$id = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_INVOICE_STATUS => 1,
			TurnusTableMap::COL_WORK_POSITION_ID => 1,
			TurnusTableMap::COL_DATE_FROM => '2026-06-10',
			TurnusTableMap::COL_DATE_TO => '2026-06-20',
		]);

		self::assertEquals([
			new RelatedTurnusRow(
				id: $id,
				dateFrom: new DateTimeImmutable('2026-06-10'),
				dateTo: new DateTimeImmutable('2026-06-20'),
				statusLabel: 'Aktívny',
				statusColor: '#198754',
				familyId: $familyId,
				familyName: 'Maria Turnusova',
				familyProjectNumber: 'DE-TURNUS',
				isFamilyDeleted: false,
				babysitterId: $babysitterId,
				babysitterName: 'Anna Care',
				workPosition: 'Opatrovanie',
				invoiceStatusLabel: 'Neuhradená',
				// Germany counts the same as Austria, see TurnusInvoicePaymentStatusService.
				isInvoiceUnpaid: true,
			),
		], $this->query()->findForFamily($familyId));
	}

	/** A turnus without a babysitter, a status and dates must not disappear. */
	public function testFindForFamilyReturnsABareTurnusWithEmptyValues(): void
	{
		$familyId = TestDatabase::createFamily([FamilyTableMap::COL_STATE => self::Germany, FamilyTableMap::COL_DELETED => 1]);
		$id = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_STATUS => 0,
			TurnusTableMap::COL_DATE_FROM => null,
			TurnusTableMap::COL_DATE_TO => null,
		]);

		self::assertEquals(
			[new RelatedTurnusRow($id, null, null, '', '', $familyId, 'Maria Rodina', '', true, 0, '', '', '', false)],
			$this->query()->findForFamily($familyId),
		);
	}

	public function testFindForFamilySortsTurnusesWithoutADateFirstThenTheNewest(): void
	{
		$familyId = TestDatabase::createFamily();
		$create = static fn (?string $dateFrom, int $deleted = 0): int => TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_DATE_FROM => $dateFrom,
			TurnusTableMap::COL_DELETED => $deleted,
		]);
		$oldId = $create('2026-01-01');
		$undatedId = $create(null);
		$newId = $create('2026-03-01');
		$sameDayId = $create('2026-03-01');
		$undatedLaterId = $create(null);
		$create('2026-04-01', deleted: 1);
		TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => TestDatabase::createFamily()]);

		self::assertSame(
			[$undatedLaterId, $undatedId, $sameDayId, $newId, $oldId],
			array_column($this->query()->findForFamily($familyId), 'id'),
		);
		self::assertSame([], $this->query()->findForFamily(999_999));
	}

	/** The card of a babysitter marks a turnus by the same rule as the turnus list. */
	public function testFindForBabysitterReturnsItsTurnusesAndMarksTheUnpaidOnes(): void
	{
		$familyId = TestDatabase::createFamily([FamilyTableMap::COL_STATE => self::Germany]);
		$slovakFamilyId = TestDatabase::createFamily([FamilyTableMap::COL_STATE => 1]);
		$babysitterId = TestDatabase::createBabysitter();
		$create = static fn (array $values = []): int => TestDatabase::createTurnus($values + [
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_STATUS => 1,
			TurnusTableMap::COL_INVOICE_STATUS => 1,
			TurnusTableMap::COL_DATE_FROM => '2026-06-10',
		]);
		$unpaidId = $create();
		$withoutStatusId = $create([TurnusTableMap::COL_INVOICE_STATUS => 0]);
		$paidId = $create([TurnusTableMap::COL_INVOICE_STATUS => 3]);
		$stornoId = $create([TurnusTableMap::COL_STATUS => 30]);
		$slovakId = $create([TurnusTableMap::COL_FAMILY_ID => $slovakFamilyId]);
		$create([TurnusTableMap::COL_DELETED => 1]);
		$create([TurnusTableMap::COL_BABYSITTER_ID => TestDatabase::createBabysitter()]);

		self::assertSame([
			[$slovakId, 'Neuhradená', false],
			[$stornoId, 'Neuhradená', false],
			[$paidId, '', false],
			[$withoutStatusId, '', true],
			[$unpaidId, 'Neuhradená', true],
		], array_map(
			static fn (RelatedTurnusRow $row): array => [$row->id, $row->invoiceStatusLabel, $row->isInvoiceUnpaid],
			$this->query()->findForBabysitter($babysitterId),
		));
		self::assertSame([], $this->query()->findForBabysitter(999_999));
	}

	private function query(): RelatedTurnusQuery
	{
		return $this->getContainer()->getByType(RelatedTurnusQuery::class);
	}
}
