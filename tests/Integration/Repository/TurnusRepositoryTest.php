<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Turnus\TurnusDetail;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Repository\BabysitterRepository;
use App\Model\Repository\FamilyRepository;
use App\Model\Repository\TurnusRepository;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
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

	public function testCreateForFamilyTakesOverItsPartnerAndManager(): void
	{
		$creatorId = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'turnus.creator@example.test']);
		$managerId = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'turnus.manager@example.test']);
		$partnerId = TestDatabase::createPartner();
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_USER_ID => $managerId,
		]);
		$family = $this->getContainer()->getByType(FamilyRepository::class)->find($familyId);
		self::assertNotNull($family);

		$this->assertCreated([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_PARTNER_ID => $partnerId,
			TurnusTableMap::COL_USER_ID => $managerId,
			TurnusTableMap::COL_USER_CREATED => $creatorId,
			TurnusTableMap::COL_BABYSITTER_ID => 0,
			TurnusTableMap::COL_AGENCY_ID => 0,
		], $this->repository()->createForFamily($family, $creatorId));
	}

	public function testCreateForBabysitterTakesOverTheAgency(): void
	{
		$creatorId = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'turnus.creator@example.test']);
		$agencyId = TestDatabase::createAgency();
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId]);
		$babysitter = $this->getContainer()->getByType(BabysitterRepository::class)->find($babysitterId);
		self::assertNotNull($babysitter);

		$this->assertCreated([
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_AGENCY_ID => $agencyId,
			TurnusTableMap::COL_USER_CREATED => $creatorId,
			TurnusTableMap::COL_USER_ID => 0,
			TurnusTableMap::COL_FAMILY_ID => 0,
			TurnusTableMap::COL_PARTNER_ID => 0,
		], $this->repository()->createForBabysitter($babysitter, $creatorId));
	}

	public function testFindReturnsTheStoredFields(): void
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
			TurnusTableMap::COL_USER_CREATED => $userId,
			TurnusTableMap::COL_AGENCY_ID => $agencyId,
			TurnusTableMap::COL_PARTNER_ID => $partnerId,
			TurnusTableMap::COL_PREINVOICE_NUMBER => 'PRE-AG4',
			TurnusTableMap::COL_INVOICE_NUMBER => 'INV-AG4',
			TurnusTableMap::COL_FEE => 1000.5,
			TurnusTableMap::COL_REMAINING_PAYMENT => 123.45,
			TurnusTableMap::COL_NOTICE => 'Turnus notice',
			TurnusTableMap::COL_COMPLAINT => 'Complaint text',
		]);

		$turnus = $this->repository()->find($turnusId);

		self::assertNotNull($turnus);
		self::assertSame(1, $turnus->statusId);
		self::assertSame($familyId, $turnus->familyId);
		self::assertSame($babysitterId, $turnus->babysitterId);
		self::assertSame('2026-06-15', $turnus->dateFrom?->format('Y-m-d'));
		self::assertSame('2026-07-15', $turnus->dateTo?->format('Y-m-d'));
		self::assertSame($userId, $turnus->userId);
		self::assertSame('Test User', $turnus->createdByName);
		self::assertSame($agencyId, $turnus->agencyId);
		self::assertSame($partnerId, $turnus->partnerId);
		self::assertSame('PRE-AG4', $turnus->preinvoiceNumber);
		self::assertSame('INV-AG4', $turnus->invoiceNumber);
		self::assertSame('1000.5', $turnus->fee);
		self::assertSame('123.45', $turnus->remainingPayment);
		self::assertSame('Turnus notice', $turnus->notice);
		self::assertSame('Complaint text', $turnus->complaint);
	}

	public function testFindSaysForWhomTheTurnusIsAndSkipsADeletedOne(): void
	{
		$find = fn (int $babysitterId, int $deleted = 0): ?TurnusDetail => $this->repository()->find(TestDatabase::createTurnus([
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_DELETED => $deleted,
		]));
		$create = static fn (int $type): int => TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_TYPE => $type]);

		self::assertSame(PersonType::WORKER, $find($create(2))?->workerType);
		self::assertTrue($find($create(2))->isForWorker());
		self::assertSame(PersonType::BABYSITTER, $find($create(1))?->workerType);
		// A card without a valid type, nobody and a card that no longer exists.
		foreach ([$create(0), 0, 999_999] as $babysitterId) {
			$turnus = $find($babysitterId);
			self::assertNotNull($turnus);
			self::assertNull($turnus->workerType);
			self::assertFalse($turnus->isForWorker());
		}
		self::assertNull($find($create(1), deleted: 1));
		self::assertNull($this->repository()->find(999_999));
	}

	public function testSoftDeleteKeepsTheRow(): void
	{
		$repository = $this->repository();
		$turnusId = TestDatabase::createTurnus();

		$repository->softDelete($turnusId);

		$row = $this->getDatabase()->table(TurnusTableMap::TABLE_NAME)->get($turnusId);

		self::assertNotNull($row);
		self::assertSame(1, (int) $row->{TurnusTableMap::COL_DELETED});
	}

	public function testRestoreWaitsForTheDeletedFamily(): void
	{
		$repository = $this->repository();
		$create = static fn (int $familyId, int $deleted = 1): int => TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_DELETED => $deleted,
		]);
		$livingFamilyId = TestDatabase::createFamily();
		$id = $create($livingFamilyId);
		$otherId = $create($livingFamilyId);
		$blockedId = $create(TestDatabase::createFamily([FamilyTableMap::COL_DELETED => 1]));
		self::assertTrue($repository->isDeleted($id));

		self::assertTrue($repository->restore($id));
		self::assertFalse($repository->isDeleted($id));
		self::assertTrue($repository->isDeleted($otherId));
		self::assertFalse($repository->restore($id));
		self::assertFalse($repository->restore($blockedId));
		self::assertTrue($repository->isDeleted($blockedId));
		self::assertFalse($repository->isDeleted(999_999));
		// A family that no longer exists cannot be restored first, so it does not block its turnus.
		self::assertTrue($repository->restore($create(999_999)));
		self::assertTrue($repository->restore($create(0)));
	}

	/**
	 * @param array<string, int> $expected
	 */
	private function assertCreated(array $expected, int $turnusId): void
	{
		$row = $this->getDatabase()->table(TurnusTableMap::TABLE_NAME)->get($turnusId);
		self::assertNotNull($row);
		$actual = [];
		foreach (array_keys($expected) as $column) {
			$actual[$column] = (int) $row->{$column};
		}

		self::assertSame($expected, $actual);
		self::assertSame(date('Y-m-d'), $row->{TurnusTableMap::COL_DATE_CREATED}->format('Y-m-d'));
		self::assertSame(0, (int) $row->{TurnusTableMap::COL_DELETED});
	}

	private function repository(): TurnusRepository
	{
		return $this->getContainer()->getByType(TurnusRepository::class);
	}
}
