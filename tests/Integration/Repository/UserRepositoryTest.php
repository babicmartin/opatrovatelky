<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\Entity\UserEntity;
use App\Model\Repository\UserRepository;
use App\Model\Table\UserTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class UserRepositoryTest extends DatabaseTestCase
{
	public function testUserRepositoryUpdatesPasswordAndImage(): void
	{
		$repository = $this->getContainer()->getByType(UserRepository::class);
		$userId = $repository->createEmptyUser('initial-hash');
		$this->getDatabase()->table(UserTableMap::TABLE_NAME)->wherePrimary($userId)->update([
			UserTableMap::COL_NAME => 'Agent',
			UserTableMap::COL_SECOND_NAME => 'Five',
			UserTableMap::COL_ACRONYM => 'A5',
			UserTableMap::COL_EMAIL => 'agent.five@example.test',
			UserTableMap::COL_PERMISSION => 5,
			UserTableMap::COL_ACTIVE => 2,
		]);

		$repository->changePasswordHash($userId, 'updated-hash');
		$repository->updateImage($userId, 'avatar.png');

		$userRow = $repository->findById($userId);
		$userEntity = $repository->findById($userId, true);
		$managementRows = $repository->findManagementRows();
		$managementRow = array_values(array_filter(
			$managementRows,
			static fn (array $row): bool => $row['id'] === $userId,
		))[0] ?? null;

		self::assertNotNull($userRow);
		self::assertSame('Agent', $userRow->{UserTableMap::COL_NAME});
		self::assertSame('Five', $userRow->{UserTableMap::COL_SECOND_NAME});
		self::assertSame('A5', $userRow->{UserTableMap::COL_ACRONYM});
		self::assertSame('agent.five@example.test', $userRow->{UserTableMap::COL_EMAIL});
		self::assertSame('updated-hash', $userRow->{UserTableMap::COL_PASSWORD});
		self::assertSame('avatar.png', $userRow->{UserTableMap::COL_IMAGE});
		self::assertSame(5, (int) $userRow->{UserTableMap::COL_PERMISSION});
		self::assertSame(2, (int) $userRow->{UserTableMap::COL_ACTIVE});
		self::assertInstanceOf(UserEntity::class, $userEntity);
		self::assertSame($userId, $userEntity->getId());
		self::assertSame(1, $userEntity->sessionVersion);
		self::assertArrayNotHasKey(10, $repository->findPermissionOptions(false));
		self::assertSame('CEO', $repository->findPermissionOptions(false)[5]);
		self::assertNotNull($managementRow);
		self::assertSame('CEO', $managementRow['permissionName']);
		self::assertSame('Neaktívny', $managementRow['activeStatus']);
	}

	/**
	 * A record keeps the person saved in it, but an administrator or an inactive colleague
	 * who is not saved there is never on offer.
	 */
	public function testOptionsOfferActivePeopleBelowTheAdministratorAndThoseAlreadySaved(): void
	{
		$repository = $this->getContainer()->getByType(UserRepository::class);
		$create = static fn (string $surname, int $permission, int $active): int => TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Jan',
			UserTableMap::COL_SECOND_NAME => $surname,
			UserTableMap::COL_EMAIL => strtolower($surname) . '@example.test',
			UserTableMap::COL_PERMISSION => $permission,
			UserTableMap::COL_ACTIVE => $active,
		]);
		$secondId = $create('Zeleny', 3, 1);
		$firstId = $create('Biely', 5, 1);
		$inactiveId = $create('Neaktivny', 3, 2);
		$adminId = $create('Admin', 10, 1);
		$create('Cudzi', 10, 1);

		$active = [0 => '---', $firstId => 'Biely Jan', $secondId => 'Zeleny Jan'];
		self::assertSame($active, $repository->findOptions());
		self::assertSame($active, $repository->findOptions([0, $firstId, 999_999]));
		self::assertSame(
			$active + [$adminId => 'Admin Jan', $inactiveId => 'Neaktivny Jan'],
			$repository->findOptions([$inactiveId, $adminId]),
		);
	}
}
