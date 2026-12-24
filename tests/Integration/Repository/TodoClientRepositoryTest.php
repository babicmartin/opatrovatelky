<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Todo\TodoDetail;
use App\Model\Query\Todo\TodoViewer;
use App\Model\Repository\TodoClientRepository;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TodoClientTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * Who may see which task is in TodoListQueryTest, the rule is one for the lists and for the detail.
 */
final class TodoClientRepositoryTest extends DatabaseTestCase
{
	private const int Me = 71;
	private const int Colleague = 72;

	private TodoClientRepository $repository;

	protected function setUp(): void
	{
		parent::setUp();

		$this->repository = $this->getContainer()->getByType(TodoClientRepository::class);
	}

	public function testDetailHasEveryValueOfTheTask(): void
	{
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Todo',
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-TODO',
		]);
		$babysitterId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_NAME => 'Anna',
			OpatrovatelkaTableMap::COL_SURNAME => 'Todo',
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-TODO',
		]);
		$id = TestDatabase::insert(TodoClientTableMap::TABLE_NAME, [
			TodoClientTableMap::COL_FAMILY_ID => $familyId,
			TodoClientTableMap::COL_BABYSITTER_ID => $babysitterId,
			TodoClientTableMap::COL_TODO_FROM_USER => self::Me,
			TodoClientTableMap::COL_TODO_TO_USER_1 => self::Colleague,
			TodoClientTableMap::COL_TODO_TO_USER_2 => 73,
			TodoClientTableMap::COL_TODO_CREATED => '2026-06-01',
			TodoClientTableMap::COL_TODO_DEADLINE => '2026-06-10',
			TodoClientTableMap::COL_TITLE => 'Visible todo',
			TodoClientTableMap::COL_DESCRIPTION => 'Visible description',
			TodoClientTableMap::COL_ANSWER => 'Visible answer',
			TodoClientTableMap::COL_STATUS => 2,
		]);

		self::assertEquals(new TodoDetail(
			id: $id,
			familyId: $familyId,
			familyName: 'Maria Todo F-TODO',
			babysitterId: $babysitterId,
			babysitterName: 'Anna Todo B-TODO',
			fromUserId: self::Me,
			toUser1Id: self::Colleague,
			toUser2Id: 73,
			dateCreated: new DateTimeImmutable('2026-06-01'),
			deadline: new DateTimeImmutable('2026-06-10'),
			title: 'Visible todo',
			description: 'Visible description',
			answer: 'Visible answer',
			statusId: 2,
		), $this->repository->find($id, new TodoViewer(self::Me, false)));
	}

	public function testTaskWithoutValuesHasEmptyOnes(): void
	{
		$id = TestDatabase::insert(TodoClientTableMap::TABLE_NAME, [TodoClientTableMap::COL_FAMILY_ID => 999, TodoClientTableMap::COL_BABYSITTER_ID => 998]);

		self::assertEquals(
			new TodoDetail($id, 999, '', 998, '', 0, 0, 0, null, null, '', '', '', 0),
			$this->repository->find($id, new TodoViewer(self::Me, false)),
		);
	}

	public function testTaskThatDoesNotExistIsNotFound(): void
	{
		$viewer = new TodoViewer(self::Me, true);

		self::assertNull($this->repository->find(999_999, $viewer));
		self::assertFalse($this->repository->isVisible(999_999, $viewer));
	}

	public function testNewTaskBelongsToItsAuthorAndIsCreatedToday(): void
	{
		$task = $this->repository->find($this->repository->createEmptyTodo(self::Me), new TodoViewer(self::Me, false));

		self::assertNotNull($task);
		self::assertSame(self::Me, $task->fromUserId);
		self::assertSame(date('Y-m-d'), $task->dateCreated?->format('Y-m-d'));
	}
}
