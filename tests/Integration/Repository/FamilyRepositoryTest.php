<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Family\FamilyDetail;
use App\Model\Enum\Family\FamilyType;
use App\Model\Repository\FamilyRepository;
use App\Model\Table\FamilyTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\ClientNumberRaceTrait;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class FamilyRepositoryTest extends DatabaseTestCase
{
	use ClientNumberRaceTrait;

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

	/** Every column has its own value, so two swapped ones do not go unnoticed. */
	public function testFindReturnsTheWholeProject(): void
	{
		$id = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-AG4-001',
			FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value,
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Familia',
			FamilyTableMap::COL_STREET => 'Hauptstrasse',
			FamilyTableMap::COL_STREET_NUMBER => '12/A',
			FamilyTableMap::COL_PSC => '1010',
			FamilyTableMap::COL_CITY => 'Wien',
			FamilyTableMap::COL_STATE => 2,
			FamilyTableMap::COL_PHONE => '+431111111',
			FamilyTableMap::COL_DATE_START => '2026-06-01',
			FamilyTableMap::COL_DATE_TO => '2026-12-31',
			FamilyTableMap::COL_STATUS => 3,
			FamilyTableMap::COL_PERSON_NAME => 'Karl',
			FamilyTableMap::COL_PERSON_SURNAME => 'Kontakt',
			FamilyTableMap::COL_PERSON_PHONE => '+432222222',
			FamilyTableMap::COL_PERSON_EMAIL => 'karl@example.test',
			FamilyTableMap::COL_PATIENT_PHONE => '+433333333',
			FamilyTableMap::COL_NOTICE => 'Notice',
			FamilyTableMap::COL_BILLING => 'Billing',
			FamilyTableMap::COL_PARTNER_ID => 4,
			FamilyTableMap::COL_USER_ID => 5,
			FamilyTableMap::COL_ACQUIRED_BY_USER_ID => 6,
			FamilyTableMap::COL_ORDER_STATUS => 7,
			FamilyTableMap::COL_CONTRACT_STATUS => 8,
			FamilyTableMap::COL_COMPANY_NAME => 'Agent 4 GmbH',
			FamilyTableMap::COL_EMPLOYER => 'Employer',
			FamilyTableMap::COL_ACCOMMODATION_ADDRESS => 'Accommodation',
			FamilyTableMap::COL_DE_PROJECT_NUMBER => 'DE-AG4-77',
			FamilyTableMap::COL_PROJECT_DESCRIPTION => 'Description',
			FamilyTableMap::COL_PROJECT_POSITIONS => 'Positions',
			FamilyTableMap::COL_PROJECT_AVAILABLE_POSITIONS => 'Available positions',
			FamilyTableMap::COL_WORK_STATUS_STAFF => 9,
		]);

		self::assertEquals(new FamilyDetail(
			id: $id,
			type: FamilyType::PROJECT,
			clientNumber: 'F-AG4-001',
			name: 'Maria',
			surname: 'Familia',
			street: 'Hauptstrasse',
			streetNumber: '12/A',
			psc: '1010',
			city: 'Wien',
			countryId: 2,
			phone: '+431111111',
			dateStart: new DateTimeImmutable('2026-06-01'),
			dateTo: new DateTimeImmutable('2026-12-31'),
			statusId: 3,
			personName: 'Karl',
			personSurname: 'Kontakt',
			personPhone: '+432222222',
			personEmail: 'karl@example.test',
			patientPhone: '+433333333',
			notice: 'Notice',
			billing: 'Billing',
			partnerId: 4,
			userId: 5,
			acquiredByUserId: 6,
			orderStatusId: 7,
			contractStatusId: 8,
			companyName: 'Agent 4 GmbH',
			employer: 'Employer',
			accommodationAddress: 'Accommodation',
			deProjectNumber: 'DE-AG4-77',
			projectDescription: 'Description',
			projectPositions: 'Positions',
			projectAvailablePositions: 'Available positions',
			workStatusStaffId: 9,
		), $this->repository()->find($id));
	}

	public function testFindReturnsANewFamilyWithEmptyValuesAndNoDeletedOne(): void
	{
		$repository = $this->repository();
		$family = $repository->find($repository->createEmptyFamily());

		self::assertNotNull($family);
		self::assertSame(FamilyType::FAMILY, $family->type);
		self::assertFalse($family->isProject());
		self::assertSame('', $family->clientNumber);
		self::assertSame('', $family->surname);
		self::assertNull($family->dateStart);
		self::assertNull($family->dateTo);
		self::assertSame(0, $family->partnerId);

		self::assertNull($repository->find(TestDatabase::createFamily([FamilyTableMap::COL_DELETED => 1])));
		self::assertNull($repository->find(999_999));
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
		$create = static fn (string $surname, string $number, int $deleted): int => TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => $surname,
			FamilyTableMap::COL_CLIENT_NUMBER => $number,
			FamilyTableMap::COL_DELETED => $deleted,
		]);
		$livingId = $create('Biela', 'F-1', 0);
		$deletedId = $create('Zmazana', 'F-2', 1);
		$create('Ina zmazana', 'F-3', 1);

		$turnus = [0 => '---', $livingId => 'Biela Maria, F-1'];
		self::assertSame($turnus, $repository->findOptionsForTurnus());
		self::assertSame($turnus, $repository->findOptionsForTurnus($livingId));
		self::assertSame($turnus + [$deletedId => 'Zmazana Maria, F-2 (zmazaná)'], $repository->findOptionsForTurnus($deletedId));

		$todo = [0 => '---', $livingId => 'Biela Maria F-1'];
		self::assertSame($todo, $repository->findOptionsForTodo());
		self::assertSame($todo + [$deletedId => 'Zmazana Maria F-2 (zmazaná)'], $repository->findOptionsForTodo($deletedId));
	}

	/** The number of a deleted family stays taken and the deleted family itself gets none. */
	public function testClientNumberIsTheFirstFreeOneOfTheYear(): void
	{
		$prefix = 'KN' . date('y');
		TestDatabase::createFamily([FamilyTableMap::COL_CLIENT_NUMBER => $prefix . '001']);
		TestDatabase::createFamily([FamilyTableMap::COL_CLIENT_NUMBER => $prefix . '002', FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily([FamilyTableMap::COL_CLIENT_NUMBER => $prefix . '004']);
		$repository = $this->repository();
		$firstId = $repository->createEmptyFamily();
		$secondId = $repository->createEmptyProject();
		$deletedId = TestDatabase::createFamily([FamilyTableMap::COL_CLIENT_NUMBER => '', FamilyTableMap::COL_DELETED => 1]);

		foreach ([$firstId, $secondId, $deletedId, $firstId] as $id) {
			$repository->generateClientNumberIfMissing($id);
		}

		self::assertSame($prefix . '003', $repository->find($firstId)?->clientNumber);
		self::assertSame($prefix . '005', $repository->find($secondId)?->clientNumber);
		self::assertSame('', $this->getDatabase()->table(FamilyTableMap::TABLE_NAME)->get($deletedId)?->{FamilyTableMap::COL_CLIENT_NUMBER});
	}

	/** Somebody else saves the number after the used ones were read. */
	public function testNumberTakenInTheMeantimeIsReplacedByTheNextFreeOne(): void
	{
		$prefix = 'KN' . date('y');
		$repository = $this->repository();
		$id = $repository->createEmptyFamily();

		$this->runWithNumberTaken(
			static fn (): int => TestDatabase::createFamily([FamilyTableMap::COL_CLIENT_NUMBER => $prefix . '001']),
			static fn () => $repository->generateClientNumberIfMissing($id),
		);

		self::assertSame($prefix . '002', $repository->find($id)?->clientNumber);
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
