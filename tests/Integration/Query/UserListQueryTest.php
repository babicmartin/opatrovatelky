<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\User\CalendarUserRow;
use App\Model\DTO\User\UserListRow;
use App\Model\Query\User\UserListQuery;
use App\Model\Table\UserTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class UserListQueryTest extends DatabaseTestCase
{
	private UserListQuery $query;

	protected function setUp(): void
	{
		parent::setUp();

		$this->query = $this->getContainer()->getByType(UserListQuery::class);
	}

	/**
	 * The whole objects are compared, so nothing else about the account, such as the password, gets out.
	 */
	public function testListHasEveryAccountTheNewestFirst(): void
	{
		$adminId = TestDatabase::createUser([UserTableMap::COL_IMAGE => 'admin.jpg']);
		$inactiveId = TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Jana',
			UserTableMap::COL_SECOND_NAME => 'Bývalá',
			UserTableMap::COL_ACRONYM => 'JB',
			UserTableMap::COL_EMAIL => 'jana@example.test',
			UserTableMap::COL_PERMISSION => 5,
			UserTableMap::COL_COLOR => 'red;zoom:9',
			UserTableMap::COL_ACTIVE => 0,
		]);
		$bareId = $this->createBareUser([UserTableMap::COL_PERMISSION => 4]);

		self::assertEquals([
			new UserListRow($bareId, '', '', '', '', '', 4, '', true),
			new UserListRow(
				id: $inactiveId,
				name: 'Jana Bývalá',
				acronym: 'JB',
				email: 'jana@example.test',
				color: 'red;zoom:9',
				image: '',
				permissionId: 5,
				permissionName: 'CEO',
				isActive: false,
			),
			new UserListRow($adminId, 'Test User', 'TU', 'test.user@example.test', '#8A2062', 'admin.jpg', 10, 'Admin', true),
		], $this->query->find());
	}

	public function testCalendarHasActivePeopleBelowTheAdministratorAndTheNamedOnes(): void
	{
		$lastId = $this->createDealer('Zelená', [UserTableMap::COL_COLOR => 'red;zoom:9', UserTableMap::COL_IMAGE => 'jana.jpg']);
		$leftId = $this->createDealer('Bývalá', [UserTableMap::COL_ACTIVE => 0]);
		$this->createDealer('Odišla', [UserTableMap::COL_ACTIVE => 0]);
		$adminId = $this->createDealer('Adminová', [UserTableMap::COL_PERMISSION => 10]);
		$bareId = $this->createBareUser([UserTableMap::COL_PERMISSION => 2]);

		$bare = new CalendarUserRow($bareId, '', '', '');
		$last = new CalendarUserRow(id: $lastId, name: 'Jana Zelená', color: 'red;zoom:9', image: 'jana.jpg');

		self::assertEquals([$bare, $last], $this->query->findForCalendar());
		self::assertEquals(
			[$bare, new CalendarUserRow($leftId, 'Jana Bývalá', '#8A2062', ''), $last],
			$this->query->findForCalendar([$lastId, $leftId, $adminId, 999_999]),
		);
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createDealer(string $surname, array $values = []): int
	{
		return TestDatabase::createUser($values + [
			UserTableMap::COL_NAME => 'Jana',
			UserTableMap::COL_SECOND_NAME => $surname,
			UserTableMap::COL_EMAIL => $surname . '@example.test',
			UserTableMap::COL_PERMISSION => 3,
		]);
	}

	/**
	 * Account of the old CRM: every column that may be empty is empty.
	 *
	 * @param array<string, mixed> $values
	 */
	private function createBareUser(array $values): int
	{
		return TestDatabase::createUser($values + [
			UserTableMap::COL_NAME => null,
			UserTableMap::COL_SECOND_NAME => null,
			UserTableMap::COL_ACRONYM => null,
			UserTableMap::COL_EMAIL => null,
			UserTableMap::COL_COLOR => null,
			UserTableMap::COL_IMAGE => null,
		]);
	}
}
