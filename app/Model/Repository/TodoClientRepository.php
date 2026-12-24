<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Todo\TodoDetail;
use App\Model\Query\Todo\TodoViewer;
use App\Model\Query\Todo\TodoVisibilityConditionsFactory;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;
use Nette\Database\Table\ActiveRow;

class TodoClientRepository extends BaseRepository
{
	public function __construct(
		Explorer $database,
		DateService $dateService,
		private readonly TodoVisibilityConditionsFactory $visibilityConditionsFactory,
	) {
		parent::__construct($database, $dateService);
	}

	protected function getTableName(): string
	{
		return TodoClientTableMap::TABLE_NAME;
	}

	/**
	 * Detail of a task; one that the viewer may not see is not found.
	 */
	public function find(int $id, TodoViewer $viewer): ?TodoDetail
	{
		$row = $this->findVisibleRow($id, $viewer);
		if ($row === null) {
			return null;
		}

		$familyId = (int) $row->{TodoClientTableMap::COL_FAMILY_ID};
		$babysitterId = (int) $row->{TodoClientTableMap::COL_BABYSITTER_ID};
		$family = $familyId > 0 ? $this->database->table(FamilyTableMap::TABLE_NAME)->get($familyId) : null;
		$babysitter = $babysitterId > 0 ? $this->database->table(OpatrovatelkaTableMap::TABLE_NAME)->get($babysitterId) : null;

		return new TodoDetail(
			id: (int) $row->{TodoClientTableMap::COL_ID},
			familyId: $familyId,
			familyName: $family === null ? '' : trim(
				$family->{FamilyTableMap::COL_NAME} . ' ' . $family->{FamilyTableMap::COL_SURNAME} . ' ' . $family->{FamilyTableMap::COL_CLIENT_NUMBER},
			),
			babysitterId: $babysitterId,
			babysitterName: $babysitter === null ? '' : trim(
				$babysitter->{OpatrovatelkaTableMap::COL_NAME} . ' ' . $babysitter->{OpatrovatelkaTableMap::COL_SURNAME}
				. ' ' . $babysitter->{OpatrovatelkaTableMap::COL_CLIENT_NUMBER},
			),
			fromUserId: (int) $row->{TodoClientTableMap::COL_TODO_FROM_USER},
			toUser1Id: (int) $row->{TodoClientTableMap::COL_TODO_TO_USER_1},
			toUser2Id: (int) $row->{TodoClientTableMap::COL_TODO_TO_USER_2},
			dateCreated: $this->dateService->tryCreateFromDb((string) $row->{TodoClientTableMap::COL_TODO_CREATED}),
			deadline: $this->dateService->tryCreateFromDb((string) $row->{TodoClientTableMap::COL_TODO_DEADLINE}),
			title: (string) $row->{TodoClientTableMap::COL_TITLE},
			description: (string) $row->{TodoClientTableMap::COL_DESCRIPTION},
			answer: (string) $row->{TodoClientTableMap::COL_ANSWER},
			statusId: (int) $row->{TodoClientTableMap::COL_STATUS},
		);
	}

	/**
	 * False also for a task that does not exist.
	 */
	public function isVisible(int $id, TodoViewer $viewer): bool
	{
		return $this->findVisibleRow($id, $viewer) !== null;
	}

	public function createEmptyTodo(int $createdByUserId): int
	{
		$row = $this->insert([
			TodoClientTableMap::COL_TODO_FROM_USER => $createdByUserId,
			TodoClientTableMap::COL_TODO_CREATED => date('Y-m-d'),
		]);

		if (!$row instanceof ActiveRow) {
			throw new \RuntimeException('Todo row was not created.');
		}

		return (int) $row->{TodoClientTableMap::COL_ID};
	}

	private function findVisibleRow(int $id, TodoViewer $viewer): ?Row
	{
		return $this->database->query(
			'SELECT tc.* FROM ' . TodoClientTableMap::TABLE_NAME . ' tc WHERE ?',
			$this->visibilityConditionsFactory->create($viewer)
				->add('tc.' . TodoClientTableMap::COL_ID . ' = ?', $id)
				->toLiteral(),
		)->fetch();
	}
}
