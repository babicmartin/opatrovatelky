<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\Repository\FamilyRepository;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class FamilyRepositoryTest extends DatabaseTestCase
{
	public function testCreateEmptyFamilyAndProjectSetExpectedTypes(): void
	{
		$repository = $this->repository();

		$familyId = $repository->createEmptyFamily();
		$projectId = $repository->createEmptyProject();

		$family = $this->getDatabase()->table(FamilyTableMap::TABLE_NAME)->get($familyId);
		$project = $this->getDatabase()->table(FamilyTableMap::TABLE_NAME)->get($projectId);

		self::assertNotNull($family);
		self::assertNotNull($project);
		self::assertSame(1, (int) $family->{FamilyTableMap::COL_TYPE});
		self::assertSame(2, (int) $project->{FamilyTableMap::COL_TYPE});
		self::assertSame(0, (int) $family->{FamilyTableMap::COL_DELETED});
		self::assertSame(0, (int) $project->{FamilyTableMap::COL_DELETED});
	}

	public function testFindUpdateRowReturnsStoredFamilyAndProjectFields(): void
	{
		$userId = TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'agent4.family@example.test',
		]);
		$partnerId = TestDatabase::createPartner();
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-AG4-001',
			FamilyTableMap::COL_TYPE => 2,
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_USER_ID => $userId,
			FamilyTableMap::COL_PHONE => '+431111111',
			FamilyTableMap::COL_DATE_START => '2026-06-01',
			FamilyTableMap::COL_DATE_TO => '2026-12-31',
			FamilyTableMap::COL_COMPANY_NAME => 'Agent 4 GmbH',
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Familia',
			FamilyTableMap::COL_CITY => 'Wien',
			FamilyTableMap::COL_DE_PROJECT_NUMBER => 'DE-AG4-77',
			FamilyTableMap::COL_STATE => 2,
			FamilyTableMap::COL_PROJECT_DESCRIPTION => 'Project description',
		]);

		$row = $this->repository()->findUpdateRow($familyId);

		self::assertNotNull($row);
		self::assertSame('F-AG4-001', $row['clientNumber']);
		self::assertSame(2, $row['type']);
		self::assertSame($partnerId, $row['partnerId']);
		self::assertSame($userId, $row['userId']);
		self::assertSame('+431111111', $row['phone']);
		self::assertSame('2026-06-01', $row['dateStart']->format('Y-m-d'));
		self::assertSame('2026-12-31', $row['dateTo']->format('Y-m-d'));
		self::assertSame('Agent 4 GmbH', $row['companyName']);
		self::assertSame('Maria', $row['name']);
		self::assertSame('Familia', $row['surname']);
		self::assertSame('Wien', $row['city']);
		self::assertSame('DE-AG4-77', $row['deProjectNumber']);
		self::assertSame(2, $row['state']);
		self::assertSame('Project description', $row['projectDescription']);
	}

	public function testFindFamilyRowsAppliesTypeFiltersAndJoins(): void
	{
		$repository = $this->repository();
		$userId = TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Agent',
			UserTableMap::COL_SECOND_NAME => 'Four',
			UserTableMap::COL_ACRONYM => 'A4',
			UserTableMap::COL_EMAIL => 'agent4.family.filter@example.test',
			UserTableMap::COL_COLOR => '#123456',
		]);
		$partnerId = TestDatabase::createPartner([
			PartnerTableMap::COL_NAME => 'Filter partner',
		]);
		$matchingId = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-AG4-101',
			FamilyTableMap::COL_NAME => 'Greta',
			FamilyTableMap::COL_SURNAME => 'Kaiser',
			FamilyTableMap::COL_STATE => 2,
			FamilyTableMap::COL_STATUS => 1,
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_CITY => 'Wien',
			FamilyTableMap::COL_USER_ID => $userId,
			FamilyTableMap::COL_PERSON_EMAIL => 'greta.kaiser@example.test',
			FamilyTableMap::COL_TYPE => 1,
		]);
		TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-AG4-102',
			FamilyTableMap::COL_SURNAME => 'Novak',
			FamilyTableMap::COL_STATE => 2,
			FamilyTableMap::COL_CITY => 'Wien',
			FamilyTableMap::COL_TYPE => 1,
		]);
		TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'P-AG4-103',
			FamilyTableMap::COL_SURNAME => 'Kaiser',
			FamilyTableMap::COL_STATE => 2,
			FamilyTableMap::COL_CITY => 'Wien',
			FamilyTableMap::COL_TYPE => 2,
		]);
		TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-AG4-104',
			FamilyTableMap::COL_SURNAME => 'Kovac',
			FamilyTableMap::COL_STATE => 2,
			FamilyTableMap::COL_CITY => 'Wien',
			FamilyTableMap::COL_TYPE => 1,
			FamilyTableMap::COL_DELETED => 1,
		]);

		$pageCount = 0;
		$totalCount = 0;
		$rows = $repository->findFamilyRows(1, 10, 2, 1, $partnerId, 'K', 'Wien', $userId, $pageCount, $totalCount);

		self::assertSame(1, $pageCount);
		self::assertSame(1, $totalCount);
		self::assertCount(1, $rows);
		self::assertSame($matchingId, $rows[0]['id']);
		self::assertSame('Greta', $rows[0]['name']);
		self::assertSame('Kaiser', $rows[0]['surname']);
		self::assertSame('Filter partner', $rows[0]['partnerName']);
		self::assertSame('A4', $rows[0]['userAcronym']);
		self::assertSame('#123456', $rows[0]['userColor']);
		self::assertSame('Aktívna', $rows[0]['statusLabel']);
	}

	public function testFindTurnusRowsForFamily(): void
	{
		$repository = $this->repository();
		$partnerId = TestDatabase::createPartner([
			PartnerTableMap::COL_NAME => 'AAA Family partner',
		]);
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-AG4-201',
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Turnusova',
			FamilyTableMap::COL_STATE => 2,
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_CITY => 'Graz',
			FamilyTableMap::COL_DE_PROJECT_NUMBER => 'DE-TURNUS',
		]);
		$babysitterId = TestDatabase::createBabysitter([
			'client_number' => 'B-AG4-201',
			'name' => 'Anna',
			'surname' => 'Care',
		]);
		$turnusId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_STATUS => 1,
			TurnusTableMap::COL_INVOICE_STATUS => 1,
			TurnusTableMap::COL_WORK_POSITION_ID => 1,
			TurnusTableMap::COL_DATE_FROM => '2026-06-10',
			TurnusTableMap::COL_DATE_TO => '2026-06-20',
		]);
		TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_DELETED => 1,
		]);

		$turnusRows = $repository->findTurnusRowsForFamily($familyId);

		self::assertCount(1, $turnusRows);
		self::assertSame($turnusId, $turnusRows[0]['id']);
		self::assertSame('Maria Turnusova', $turnusRows[0]['familyName']);
		self::assertSame('Anna Care', $turnusRows[0]['babysitterName']);
		self::assertSame('DE-TURNUS', $turnusRows[0]['familyProjectNumber']);
		self::assertSame('Opatrovanie', $turnusRows[0]['workPosition']);
		// Country 2 counts the same as country 3, see TurnusInvoicePaymentStatusService.
		self::assertTrue($turnusRows[0]['isInvoiceUnpaid']);
	}

	/**
	 * A turnus offers every family, a task the active ones and the one already saved in it.
	 */
	public function testOptionsOfATurnusAndATask(): void
	{
		$repository = $this->repository();
		$create = static fn (string $surname, string $number, int $active): int => TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => $surname,
			FamilyTableMap::COL_CLIENT_NUMBER => $number,
			FamilyTableMap::COL_ACTIVE => $active,
		]);
		$secondId = $create('Zelena', 'F-1', 1);
		$firstId = $create('Biela', 'F-2', 1);
		$inactiveId = $create('Aktivna nie', 'F-3', 0);

		self::assertSame([
			0 => '---',
			$inactiveId => 'Aktivna nie Maria, F-3',
			$firstId => 'Biela Maria, F-2',
			$secondId => 'Zelena Maria, F-1',
		], $repository->findOptionsForTurnus());

		$active = [0 => '---', $firstId => 'Biela Maria F-2', $secondId => 'Zelena Maria F-1'];
		self::assertSame($active, $repository->findOptionsForTodo());
		self::assertSame($active, $repository->findOptionsForTodo($firstId));
		self::assertSame($active + [$inactiveId => 'Aktivna nie Maria F-3'], $repository->findOptionsForTodo($inactiveId));
	}

	/**
	 * A deleted family is not offered, but a record that already has it must not lose it when saved.
	 */
	public function testDeletedFamilyIsOfferedOnlyWhereItIsSaved(): void
	{
		$repository = $this->repository();
		$create = static fn (string $surname, int $deleted): int => TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => $surname,
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-1',
			FamilyTableMap::COL_DELETED => $deleted,
		]);
		$livingId = $create('Biela', 0);
		$deletedId = $create('Zmazana', 1);
		$create('Ina zmazana', 1);

		$turnus = [0 => '---', $livingId => 'Biela Maria, F-1'];
		self::assertSame($turnus, $repository->findOptionsForTurnus());
		self::assertSame($turnus, $repository->findOptionsForTurnus($livingId));
		self::assertSame($turnus + [$deletedId => 'Zmazana Maria, F-1 (zmazaná)'], $repository->findOptionsForTurnus($deletedId));

		$todo = [0 => '---', $livingId => 'Biela Maria F-1'];
		self::assertSame($todo, $repository->findOptionsForTodo());
		self::assertSame($todo + [$deletedId => 'Zmazana Maria F-1 (zmazaná)'], $repository->findOptionsForTodo($deletedId));
	}

	public function testRestoreChangesOnlyTheDeletedFamilyWithTheId(): void
	{
		$repository = $this->repository();
		$id = TestDatabase::createFamily([FamilyTableMap::COL_DELETED => 1]);
		$otherId = TestDatabase::createFamily([FamilyTableMap::COL_DELETED => 1]);
		self::assertFalse($repository->exists($id));

		self::assertTrue($repository->restore($id));
		self::assertTrue($repository->exists($id));
		self::assertFalse($repository->exists($otherId));
		self::assertFalse($repository->restore($id));
		self::assertFalse($repository->restore(999_999));
	}

	private function repository(): FamilyRepository
	{
		return $this->getContainer()->getByType(FamilyRepository::class);
	}
}
