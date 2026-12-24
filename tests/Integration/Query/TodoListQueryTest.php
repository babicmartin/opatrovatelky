<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Todo\TodoListRow;
use App\Model\Enum\Todo\TodoStatus;
use App\Model\Query\PageRequest;
use App\Model\Query\Todo\TodoListFilter;
use App\Model\Query\Todo\TodoListQuery;
use App\Model\Query\Todo\TodoViewer;
use App\Model\Repository\TodoClientRepository;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\UserTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\QueryCounter;

final class TodoListQueryTest extends DatabaseTestCase
{
	use QueryCounter;

	private const int InProgress = 2;
	private const int Me = 71;
	private const int Colleague = 72;

	private TodoListQuery $query;

	protected function setUp(): void
	{
		parent::setUp();

		$this->query = $this->getContainer()->getByType(TodoListQuery::class);
	}

	public function testRowHasEveryValueOfTheTask(): void
	{
		$familyId = TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Rodinná', FamilyTableMap::COL_CLIENT_NUMBER => 'KN-1', FamilyTableMap::COL_DELETED => 1]);
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_SURNAME => 'Opatrovná', OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP-1']);
		foreach ([[73, 'ZA', '#111111'], [74, 'R1', '#222222'], [75, 'R2', 'red;zoom:9']] as [$id, $acronym, $color]) {
			TestDatabase::createUser(['id' => $id, UserTableMap::COL_EMAIL => $id . '@example.test', UserTableMap::COL_ACRONYM => $acronym, UserTableMap::COL_COLOR => $color]);
		}
		$bareId = $this->createTodo(0, 0, 0, 0, [TodoClientTableMap::COL_TITLE => null]);
		$id = $this->createTodo(self::InProgress, 73, 74, 75, [
			TodoClientTableMap::COL_TITLE => 'Zavolať',
			TodoClientTableMap::COL_FAMILY_ID => $familyId,
			TodoClientTableMap::COL_BABYSITTER_ID => $babysitterId,
			TodoClientTableMap::COL_TODO_CREATED => '2026-01-05',
			TodoClientTableMap::COL_TODO_DEADLINE => '2026-02-16',
		]);

		self::assertEquals([
			new TodoListRow(
				id: $id,
				title: 'Zavolať',
				familyId: $familyId,
				familySurname: 'Rodinná',
				familyClientNumber: 'KN-1',
				isFamilyDeleted: true,
				babysitterId: $babysitterId,
				babysitterSurname: 'Opatrovná',
				babysitterClientNumber: 'OP-1',
				fromUserAcronym: 'ZA',
				fromUserColor: '#111111',
				toUser1Id: 74,
				toUser1Acronym: 'R1',
				toUser1Color: '#222222',
				toUser2Id: 75,
				toUser2Acronym: 'R2',
				toUser2Color: 'red;zoom:9',
				dateCreated: new DateTimeImmutable('2026-01-05'),
				deadline: new DateTimeImmutable('2026-02-16'),
				statusId: self::InProgress,
				statusLabel: 'Hotová',
				statusColor: '#198754',
			),
			new TodoListRow($bareId, '', 0, '', '', false, 0, '', '', '', '', 0, '', '', 0, '', '', null, null, 0, '', ''),
		], $this->query->findOpen(new TodoListFilter(), new TodoViewer(null, true)));
	}

	public function testListsAndOneTaskFollowTheSameRule(): void
	{
		$repository = $this->getContainer()->getByType(TodoClientRepository::class);
		$ids = [];
		foreach ([TodoStatus::DONE, self::InProgress] as $status) {
			$ids[$status] = [
				'given by me' => $this->createTodo($status, self::Me, self::Colleague, self::Colleague),
				'first worker' => $this->createTodo($status, self::Colleague, self::Me, 0),
				'second worker' => $this->createTodo($status, self::Colleague, 0, self::Me),
				'nobody' => $this->createTodo($status, 0, 0, 0),
				'given by a colleague' => $this->createTodo($status, self::Colleague, 0, 0),
				'colleague works on it' => $this->createTodo($status, 0, self::Colleague, 0),
				'colleague is the second worker' => $this->createTodo($status, 0, 0, self::Colleague),
				'between colleagues' => $this->createTodo($status, self::Colleague, self::Colleague, self::Colleague),
			];
		}

		foreach ([
			'view all' => [new TodoViewer(self::Me, true), array_keys($ids[self::InProgress])],
			'me' => [new TodoViewer(self::Me, false), ['given by me', 'first worker', 'second worker', 'nobody']],
			// Zero in a column means nobody; it must not match a viewer without an ID.
			'nobody signed in' => [new TodoViewer(null, false), ['nobody']],
		] as $name => [$viewer, $visible]) {
			foreach ($ids as $status => $tasks) {
				$rows = $status === TodoStatus::DONE
					? $this->query->findClosed(new TodoListFilter(), $viewer, new PageRequest(1, 50))->items
					: $this->query->findOpen(new TodoListFilter(), $viewer);

				self::assertSame(array_reverse(array_values(array_intersect_key($tasks, array_flip($visible)))), array_column($rows, 'id'), $name);
				foreach ($tasks as $task => $id) {
					self::assertSame(in_array($task, $visible, true), $repository->isVisible($id, $viewer), $name . ': ' . $task);
					self::assertSame(in_array($task, $visible, true), $repository->find($id, $viewer) !== null, $name . ': ' . $task);
				}
			}
		}
	}

	public function testClosedTasksArePagedAndCountOnlyWhatTheViewerMaySee(): void
	{
		$ids = [];
		foreach (range(1, 5) as $number) {
			$ids[] = $this->createTodo(TodoStatus::DONE, self::Me, 0, 0);
			$this->createTodo(TodoStatus::DONE, self::Colleague, 0, 0);
		}
		$ids = array_reverse($ids);

		foreach ([1 => [$ids[0], $ids[1]], 2 => [$ids[2], $ids[3]], 3 => [$ids[4]], 99 => [$ids[4]]] as $page => $expected) {
			$result = $this->query->findClosed(new TodoListFilter(TodoStatus::DONE), new TodoViewer(self::Me, false), new PageRequest($page, 2));

			self::assertSame(5, $result->totalCount);
			self::assertSame($expected, array_column($result->items, 'id'), 'page ' . $page);
		}
		self::assertSame(10, $this->query->findClosed(new TodoListFilter(), new TodoViewer(self::Me, true), new PageRequest(1, 2))->totalCount);
	}

	public function testClosedTasksWithAnotherStatusAreEmptyWithoutAQuery(): void
	{
		$this->createTodo(TodoStatus::DONE, 0, 0, 0);

		foreach ([0, self::InProgress] as $statusId) {
			$selects = $this->countSelects(function () use ($statusId): void {
				$result = $this->query->findClosed(new TodoListFilter($statusId), new TodoViewer(self::Me, true), new PageRequest(1, 30));

				self::assertSame([], $result->items);
				self::assertSame(0, $result->totalCount);
			});
			self::assertSame(0, $selects);
		}
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createTodo(int $statusId, int $fromUserId, int $toUser1Id, int $toUser2Id, array $values = []): int
	{
		return TestDatabase::insert(TodoClientTableMap::TABLE_NAME, $values + [
			TodoClientTableMap::COL_STATUS => $statusId,
			TodoClientTableMap::COL_TODO_FROM_USER => $fromUserId,
			TodoClientTableMap::COL_TODO_TO_USER_1 => $toUser1Id,
			TodoClientTableMap::COL_TODO_TO_USER_2 => $toUser2Id,
		]);
	}
}
