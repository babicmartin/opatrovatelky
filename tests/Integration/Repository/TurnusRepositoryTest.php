<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\Repository\TurnusRepository;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusDocumentA1TableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class TurnusRepositoryTest extends DatabaseTestCase
{
	public function testCreateEmptyTurnusStoresCreatorAndActiveFlags(): void
	{
		$repository = $this->repository();
		$userId = TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'agent4.turnus.creator@example.test',
			UserTableMap::COL_PERMISSION => 5,
		]);

		$turnusId = $repository->createEmptyTurnus($userId);

		$row = $this->getDatabase()->table(TurnusTableMap::TABLE_NAME)->get($turnusId);

		self::assertNotNull($row);
		self::assertSame($userId, (int) $row->{TurnusTableMap::COL_USER_CREATED});
		self::assertSame($userId, (int) $row->{TurnusTableMap::COL_USER_ID});
		self::assertSame(date('Y-m-d'), $row->{TurnusTableMap::COL_DATE_CREATED}->format('Y-m-d'));
		self::assertSame(1, (int) $row->{TurnusTableMap::COL_ACTIVE});
		self::assertSame(0, (int) $row->{TurnusTableMap::COL_DELETED});
	}

	public function testFindUpdateRowReturnsStoredTurnusFields(): void
	{
		$userId = TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'agent4.turnus.update@example.test',
			UserTableMap::COL_PERMISSION => 5,
		]);
		$agencyId = TestDatabase::createAgency();
		$partnerId = TestDatabase::createPartner();
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-AG4-TU',
		]);
		$babysitterId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-AG4-TU',
		]);
		$turnusId = TestDatabase::createTurnus([
			TurnusTableMap::COL_STATUS => 1,
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_DATE_FROM => '2026-06-15',
			TurnusTableMap::COL_DATE_TO => '2026-07-15',
			TurnusTableMap::COL_USER_ID => $userId,
			TurnusTableMap::COL_AGENCY_ID => $agencyId,
			TurnusTableMap::COL_PARTNER_ID => $partnerId,
			TurnusTableMap::COL_PREINVOICE_NUMBER => 'PRE-AG4',
			TurnusTableMap::COL_INVOICE_NUMBER => 'INV-AG4',
			TurnusTableMap::COL_FEE => 1000.5,
			TurnusTableMap::COL_REMAINING_PAYMENT => 123.45,
			TurnusTableMap::COL_NOTICE => 'Turnus notice',
			TurnusTableMap::COL_COMPLAINT => 'Complaint text',
		]);

		$row = $this->repository()->findUpdateRow($turnusId);

		self::assertNotNull($row);
		self::assertSame(1, $row['status']);
		self::assertSame($familyId, $row['familyId']);
		self::assertSame($babysitterId, $row['babysitterId']);
		self::assertSame('2026-06-15', $row['dateFrom']->format('Y-m-d'));
		self::assertSame('2026-07-15', $row['dateTo']->format('Y-m-d'));
		self::assertSame($userId, $row['userId']);
		self::assertSame($agencyId, $row['agencyId']);
		self::assertSame($partnerId, $row['partnerId']);
		self::assertSame('PRE-AG4', $row['preinvoiceNumber']);
		self::assertSame('INV-AG4', $row['invoiceNumber']);
		self::assertSame(1000.5, (float) $row['fee']);
		self::assertSame(123.45, (float) $row['remainingPayment']);
		self::assertSame('Turnus notice', $row['notice']);
		self::assertSame('Complaint text', $row['complaint']);
	}

	public function testFindTurnusRowsAppliesFiltersAndSelectOptionMethods(): void
	{
		$repository = $this->repository();
		$userId = TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Agent',
			UserTableMap::COL_SECOND_NAME => 'Four',
			UserTableMap::COL_ACRONYM => 'A4',
			UserTableMap::COL_EMAIL => 'agent4.turnus.filter@example.test',
			UserTableMap::COL_PERMISSION => 5,
			UserTableMap::COL_COLOR => '#456789',
		]);
		$agencyId = TestDatabase::createAgency([
			AgencyTableMap::COL_NAME => 'Filter turnus agency',
		]);
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-AG4-TR1',
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Turnusova',
			FamilyTableMap::COL_STATE => 2,
		]);
		$babysitterId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-AG4-TR1',
			OpatrovatelkaTableMap::COL_NAME => 'Anna',
			OpatrovatelkaTableMap::COL_SURNAME => 'Care',
		]);
		$matchingId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_AGENCY_ID => $agencyId,
			TurnusTableMap::COL_USER_ID => $userId,
			TurnusTableMap::COL_STATUS => 1,
			TurnusTableMap::COL_STATUS_A1 => 1,
			TurnusTableMap::COL_INVOICE_STATUS => 1,
			TurnusTableMap::COL_DATE_FROM => '2026-06-01',
			TurnusTableMap::COL_DATE_TO => '2026-06-30',
		]);
		TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_AGENCY_ID => $agencyId,
			TurnusTableMap::COL_STATUS => 30,
		]);
		TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_AGENCY_ID => $agencyId,
			TurnusTableMap::COL_STATUS => 1,
			TurnusTableMap::COL_DELETED => 1,
		]);

		$pageCount = 0;
		$totalCount = 0;
		$rows = $repository->findTurnusRows(1, 10, 0, 1, 2, $agencyId, 0, $pageCount, $totalCount);

		self::assertSame(1, $pageCount);
		self::assertSame(1, $totalCount);
		self::assertCount(1, $rows);
		self::assertSame($matchingId, $rows[0]['id']);
		self::assertSame('Maria Turnusova', $rows[0]['familyName']);
		self::assertSame('Anna Care', $rows[0]['babysitterName']);
		self::assertSame('Filter turnus agency', $rows[0]['agencyName']);
		self::assertSame('A4', $rows[0]['userAcronym']);
		self::assertSame('Aktívny', $rows[0]['status']);
		self::assertSame('Vybavené', $repository->findStatusA1SelectOptions()[1]);
		self::assertSame('Aktívny', $repository->findStatusOptions()[1]);
		self::assertSame('Filter turnus agency', $repository->findAgencyFilterOptions(0, 1, 0, 2)[$agencyId]);
		self::assertSame('Rakúsko', $repository->findCountryFilterOptions(0, 1, 0, $agencyId)[2]);
	}

	public function testFindForMonthReturnsOnlyAustriaTurnusOverlappingMonth(): void
	{
		$repository = $this->repository();
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-AG4-MONTH',
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Monthly',
			FamilyTableMap::COL_STATE => 2,
		]);
		$excludedFamilyId = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-AG4-SK',
			FamilyTableMap::COL_NAME => 'Zuzana',
			FamilyTableMap::COL_SURNAME => 'Outside',
			FamilyTableMap::COL_STATE => 1,
		]);
		$babysitterId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-AG4-MONTH',
			OpatrovatelkaTableMap::COL_NAME => 'Anna',
			OpatrovatelkaTableMap::COL_SURNAME => 'Monthly',
		]);
		$matchingId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_STATUS => 1,
			TurnusTableMap::COL_DATE_FROM => '2026-05-20',
			TurnusTableMap::COL_DATE_TO => '2026-06-10',
			TurnusTableMap::COL_FEE => 1200.0,
			TurnusTableMap::COL_TRAVEL_COSTS_ARRIVAL => 15.0,
			TurnusTableMap::COL_TRAVEL_COSTS_DEPARTURE => 20.0,
			TurnusTableMap::COL_HOLIDAY => 2.0,
		]);
		TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_DATE_FROM => '2026-07-01',
			TurnusTableMap::COL_DATE_TO => '2026-07-31',
		]);
		TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $excludedFamilyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_DATE_FROM => '2026-06-05',
			TurnusTableMap::COL_DATE_TO => '2026-06-15',
		]);

		$rows = $repository->findForMonth(2026, 6);

		self::assertCount(1, $rows);
		self::assertSame($matchingId, $rows[0]['id']);
		self::assertSame('Maria Monthly', $rows[0]['familyName']);
		self::assertSame('Anna Monthly', $rows[0]['babysitterName']);
		self::assertSame('Aktívny', $rows[0]['status']);
		self::assertSame('1200', $rows[0]['fee']);
		self::assertSame('15', $rows[0]['travelCostsArrival']);
		self::assertSame('20', $rows[0]['travelCostsDeparture']);
		self::assertSame('2', $rows[0]['holiday']);
	}

	public function testUpdateStatusA1SoftDeleteAndSelectOptions(): void
	{
		$repository = $this->repository();
		$turnusId = TestDatabase::createTurnus();

		$repository->updateStatusA1($turnusId, 1);
		$repository->softDelete($turnusId);

		$row = $this->getDatabase()->table(TurnusTableMap::TABLE_NAME)->get($turnusId);

		self::assertNotNull($row);
		self::assertSame(1, (int) $row->{TurnusTableMap::COL_STATUS_A1});
		self::assertSame(1, (int) $row->{TurnusTableMap::COL_DELETED});
		self::assertSame('Vybavené', $this->getDatabase()->table(StatusDocumentA1TableMap::TABLE_NAME)->get(1)?->{StatusDocumentA1TableMap::COL_STATUS});
		self::assertSame('Mesačne', $repository->findPaymentPeriodSelectOptions()[1]);
		self::assertSame('Opatrovanie', $repository->findWorkPositionSelectOptions()[1]);
	}

	public function testAssigneeOptionsIncludeOnlyTheCurrentlyAssignedAdmin(): void
	{
		$assignedId = TestDatabase::createUser();
		$otherId = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'other.admin@example.test']);
		$dealerId = TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'dealer@example.test',
			UserTableMap::COL_PERMISSION => 3,
		]);

		$repository = $this->repository();
		self::assertArrayNotHasKey($assignedId, $repository->findUserSelectOptions());
		$options = $repository->findUserSelectOptions($assignedId);
		self::assertArrayHasKey($assignedId, $options);
		self::assertArrayHasKey($dealerId, $options);
		self::assertArrayNotHasKey($otherId, $options);
	}

	private function repository(): TurnusRepository
	{
		return $this->getContainer()->getByType(TurnusRepository::class);
	}
}
