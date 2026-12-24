<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\DeletedRecord\DeletedFamilyRow;
use App\Model\DTO\DeletedRecord\DeletedTurnusRow;
use App\Model\Enum\Family\FamilyType;
use App\Model\Query\DeletedRecord\DeletedRecordQuery;
use App\Model\Query\PageRequest;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class DeletedRecordQueryTest extends DatabaseTestCase
{
	public function testOnlyDeletedFamiliesAndProjectsAreListedTheLastDeletedFirstAndUnknownDateLast(): void
	{
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Nezmazana']);
		$unknownOlderId = $this->createDeletedFamily();
		$unknownNewerId = $this->createDeletedFamily();
		$earlierId = $this->createDeletedFamily();
		$laterId = $this->createDeletedFamily([FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value]);
		$this->logDeletion(FamilyTableMap::TABLE_NAME, $laterId, '2026-12-22 10:00:00');
		$this->logDeletion(FamilyTableMap::TABLE_NAME, $earlierId, '2026-12-21 10:00:00');

		$result = $this->query()->findFamilies(new PageRequest(1, 50));

		self::assertSame(4, $result->totalCount);
		self::assertSame(
			[$laterId, $earlierId, $unknownNewerId, $unknownOlderId],
			array_map(static fn (DeletedFamilyRow $row): int => $row->id, $result->items),
		);
		self::assertSame(FamilyType::PROJECT, $result->items[0]->type);
		self::assertSame('', $result->items[2]->deletedByName);
		self::assertNull($result->items[2]->deletedAt);
	}

	public function testFamilyRowCarriesPartnerStatusAndTheUserOfTheLastDeletion(): void
	{
		$partnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner Plus']);
		$familyId = $this->createDeletedFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'KN-1',
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Zmazana',
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
		]);
		$firstUserId = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'first@example.test', UserTableMap::COL_SECOND_NAME => 'Prvy']);
		$lastUserId = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'last@example.test', UserTableMap::COL_NAME => 'Lucia', UserTableMap::COL_SECOND_NAME => 'Posledna']);
		$this->logDeletion(FamilyTableMap::TABLE_NAME, $familyId, '2026-12-01 08:00:00', $firstUserId);
		$this->log(FamilyTableMap::TABLE_NAME, $familyId, '2026-12-02 08:00:00', $firstUserId, 'record', '{"action":"updated"}');
		$this->logDeletion(FamilyTableMap::TABLE_NAME, $familyId, '2026-12-03 08:00:00', $lastUserId);
		// None of these says that this family was deleted.
		$this->log(FamilyTableMap::TABLE_NAME, $familyId, '2026-12-04 08:00:00', $firstUserId, 'record', '{"action":"updated"}');
		$this->log(FamilyTableMap::TABLE_NAME, $familyId, '2026-12-05 08:00:00', $firstUserId, 'document', '{"action":"deleted"}');
		$this->logDeletion(TurnusTableMap::TABLE_NAME, $familyId, '2026-12-06 08:00:00', $firstUserId);
		$this->logDeletion(FamilyTableMap::TABLE_NAME, $familyId + 1, '2026-12-07 08:00:00', $firstUserId);

		$result = $this->query()->findFamilies(new PageRequest(1, 50));

		self::assertCount(1, $result->items);
		$row = $result->items[0];
		self::assertSame('KN-1', $row->clientNumber);
		self::assertSame('Maria', $row->name);
		self::assertSame('Zmazana', $row->surname);
		self::assertSame('Partner Plus', $row->partnerName);
		self::assertSame('Aktívna', $row->statusLabel);
		self::assertSame('#198754', $row->statusColor);
		self::assertSame('Lucia Posledna', $row->deletedByName);
		self::assertSame('2026-12-03 08:00:00', $row->deletedAt?->format('Y-m-d H:i:s'));
	}

	public function testTurnusRowCarriesFamilyBabysitterAndInvoice(): void
	{
		TestDatabase::createTurnus();
		$familyId = $this->createDeletedFamily([FamilyTableMap::COL_NAME => 'Maria', FamilyTableMap::COL_SURNAME => 'Zmazana']);
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_NAME => 'Eva', OpatrovatelkaTableMap::COL_SURNAME => 'Opatrova']);
		$turnusId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_PREINVOICE_NUMBER => 'PF-2026-1',
			TurnusTableMap::COL_DELETED => 1,
		]);
		$userId = TestDatabase::createUser([UserTableMap::COL_NAME => 'Lucia', UserTableMap::COL_SECOND_NAME => 'Mazala']);
		$this->logDeletion(TurnusTableMap::TABLE_NAME, $turnusId, '2026-12-20 09:30:00', $userId);

		$result = $this->query()->findTurnuses(new PageRequest(1, 50));

		self::assertSame(1, $result->totalCount);
		self::assertCount(1, $result->items);
		$row = $result->items[0];
		self::assertSame($turnusId, $row->id);
		self::assertSame('Maria Zmazana', $row->familyName);
		self::assertTrue($row->isFamilyDeleted);
		self::assertSame('Eva Opatrova', $row->babysitterName);
		self::assertSame('2026-06-01', $row->dateFrom?->format('Y-m-d'));
		self::assertSame('2026-06-30', $row->dateTo?->format('Y-m-d'));
		self::assertSame('PF-2026-1', $row->preinvoiceNumber);
		self::assertSame('Lucia Mazala', $row->deletedByName);
		self::assertSame('2026-12-20 09:30:00', $row->deletedAt?->format('Y-m-d H:i:s'));
	}

	public function testTurnusWithoutFamilyBabysitterAndDatesIsStillListed(): void
	{
		$turnusId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => 999999,
			TurnusTableMap::COL_DATE_FROM => null,
			TurnusTableMap::COL_DATE_TO => null,
			TurnusTableMap::COL_DELETED => 1,
		]);

		$result = $this->query()->findTurnuses(new PageRequest(1, 50));

		self::assertCount(1, $result->items);
		$row = $result->items[0];
		self::assertSame($turnusId, $row->id);
		self::assertSame('', $row->familyName);
		self::assertFalse($row->isFamilyDeleted);
		self::assertSame('', $row->babysitterName);
		self::assertNull($row->dateFrom);
		self::assertSame('', $row->deletedByName);
	}

	public function testPagesFollowEachOtherAndAPagePastTheEndIsTheLastOne(): void
	{
		$ids = [];
		for ($i = 0; $i < 5; $i++) {
			$ids[] = TestDatabase::createTurnus([TurnusTableMap::COL_DELETED => 1]);
		}
		rsort($ids);

		$readIds = fn (int $page): array => array_map(
			static fn (DeletedTurnusRow $row): int => $row->id,
			$this->query()->findTurnuses(new PageRequest($page, 2))->items,
		);

		self::assertSame([$ids[0], $ids[1]], $readIds(1));
		self::assertSame([$ids[2], $ids[3]], $readIds(2));
		self::assertSame([$ids[4]], $readIds(3));
		self::assertSame([$ids[4]], $readIds(9));
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createDeletedFamily(array $overrides = []): int
	{
		return TestDatabase::createFamily($overrides + [FamilyTableMap::COL_DELETED => 1]);
	}

	private function logDeletion(string $table, int $id, string $createdAt, ?int $userId = null): void
	{
		$this->log($table, $id, $createdAt, $userId, 'record', '{"action":"deleted"}');
	}

	private function log(string $table, int $id, string $createdAt, ?int $userId, string $fieldName, string $metadata): void
	{
		TestDatabase::createChangeLog([
			ChangeLogTableMap::COL_ENTITY_TABLE => $table,
			ChangeLogTableMap::COL_ENTITY_ID => $id,
			ChangeLogTableMap::COL_FIELD_NAME => $fieldName,
			ChangeLogTableMap::COL_CREATED_AT => $createdAt,
			ChangeLogTableMap::COL_USER_ID => $userId,
			ChangeLogTableMap::COL_METADATA => $metadata,
		]);
	}

	private function query(): DeletedRecordQuery
	{
		return $this->getContainer()->getByType(DeletedRecordQuery::class);
	}
}
