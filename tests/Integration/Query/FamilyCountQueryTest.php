<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Stats\CountryCount;
use App\Model\DTO\Stats\ManagerCount;
use App\Model\DTO\Stats\StatusCount;
use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Query\Family\FamilyCountQuery;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\UserTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class FamilyCountQueryTest extends DatabaseTestCase
{
	public function testStatusAndCountryCountsLeaveOutDeletedRowsAndTheOtherType(): void
	{
		TestDatabase::insert(StatusFamilyTableMap::TABLE_NAME, [
			StatusFamilyTableMap::COL_ID => 2,
			StatusFamilyTableMap::COL_STATUS => 'Pozastavená',
			StatusFamilyTableMap::COL_COLOR => 'gray',
		]);
		TestDatabase::createFamily([FamilyTableMap::COL_STATUS => 2, FamilyTableMap::COL_STATE => 2]);
		TestDatabase::createFamily();
		TestDatabase::createFamily([FamilyTableMap::COL_STATE => 2]);
		TestDatabase::createFamily([FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily([FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value, FamilyTableMap::COL_STATE => 2]);

		$query = $this->query();

		self::assertEquals(
			[new StatusCount(1, 'Aktívna', '#198754', 2), new StatusCount(2, 'Pozastavená', 'gray', 1)],
			$query->countByStatus(FamilyType::FAMILY),
		);
		self::assertEquals(
			[new CountryCount(1, 'Slovensko', '', 1), new CountryCount(2, 'Rakúsko', '', 2)],
			$query->countByCountry(FamilyType::FAMILY),
		);
		self::assertEquals([new StatusCount(1, 'Aktívna', '#198754', 1)], $query->countByStatus(FamilyType::PROJECT));
		self::assertEquals([new CountryCount(2, 'Rakúsko', '', 1)], $query->countByCountry(FamilyType::PROJECT));
	}

	public function testEveryManagerBelowTheAdministratorIsListedByName(): void
	{
		$secondId = $this->createUser('Boris', UserRole::CEO);
		$thirdId = $this->createUser('Boris', UserRole::DEALER_JUNIOR);
		$firstId = $this->createUser('Adela', UserRole::DEALER);
		$adminId = $this->createUser('Admin', UserRole::ADMIN);
		foreach ([$firstId, $adminId] as $userId) {
			TestDatabase::createFamily([FamilyTableMap::COL_USER_ID => $userId]);
		}
		// Today's behaviour: a deleted family counts for its manager, a family of another status does not.
		TestDatabase::createFamily([FamilyTableMap::COL_USER_ID => $firstId, FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily([FamilyTableMap::COL_USER_ID => $firstId, FamilyTableMap::COL_STATUS => 2]);
		TestDatabase::createFamily([FamilyTableMap::COL_USER_ID => $thirdId, FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value]);

		self::assertEquals([
			new ManagerCount($firstId, 'Adela', 'Test', 2),
			new ManagerCount($secondId, 'Boris', 'Test', 0),
			new ManagerCount($thirdId, 'Boris', 'Test', 0),
		], $this->query()->countByManager(FamilyType::FAMILY));
		self::assertEquals([
			new ManagerCount($firstId, 'Adela', 'Test', 0),
			new ManagerCount($secondId, 'Boris', 'Test', 0),
			new ManagerCount($thirdId, 'Boris', 'Test', 1),
		], $this->query()->countByManager(FamilyType::PROJECT));
	}

	private function createUser(string $name, UserRole $role): int
	{
		return TestDatabase::createUser([
			UserTableMap::COL_NAME => $name,
			UserTableMap::COL_SECOND_NAME => 'Test',
			UserTableMap::COL_EMAIL => strtolower($name . '.' . $role->value) . '@example.test',
			UserTableMap::COL_PERMISSION => $role->getPermissionId(),
		]);
	}

	private function query(): FamilyCountQuery
	{
		return $this->getContainer()->getByType(FamilyCountQuery::class);
	}
}
