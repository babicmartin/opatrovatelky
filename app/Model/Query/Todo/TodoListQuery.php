<?php declare(strict_types=1);

namespace App\Model\Query\Todo;

use App\Model\DTO\Todo\TodoListRow;
use App\Model\Enum\Todo\TodoStatus;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusTodoTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;
use Nette\Database\SqlLiteral;

/**
 * Lists of tasks, the newest record first. A task of a deleted family stays in them.
 */
final readonly class TodoListQuery
{
	public function __construct(
		private Explorer $database,
		private DateService $dateService,
		private TodoVisibilityConditionsFactory $visibilityConditionsFactory,
	) {
	}

	/**
	 * Every task that is not done; the filter only narrows them, so asking for the done ones finds nothing.
	 *
	 * @return list<TodoListRow>
	 */
	public function findOpen(TodoListFilter $filter, TodoViewer $viewer): array
	{
		return $this->findRows(
			$this->visibilityConditionsFactory->create($viewer)
				->add('tc.' . TodoClientTableMap::COL_STATUS . ' <> ?', TodoStatus::DONE)
				->equalIfSet('tc.' . TodoClientTableMap::COL_STATUS, $filter->statusId)
				->toLiteral(),
		);
	}

	/**
	 * A page past the end shows the last one.
	 *
	 * @return PagedResult<TodoListRow>
	 */
	public function findClosed(TodoListFilter $filter, TodoViewer $viewer, PageRequest $page): PagedResult
	{
		if ($filter->statusId !== null && $filter->statusId !== TodoStatus::DONE) {
			return new PagedResult([], 0);
		}

		$where = $this->visibilityConditionsFactory->create($viewer)
			->add('tc.' . TodoClientTableMap::COL_STATUS . ' = ?', TodoStatus::DONE)
			->toLiteral();
		$totalCount = (int) $this->database
			->query('SELECT COUNT(*) FROM ' . TodoClientTableMap::TABLE_NAME . ' tc WHERE ?', $where)
			->fetchField();

		return new PagedResult(
			$this->findRows($where, new SqlLiteral('LIMIT ? OFFSET ?', [$page->itemsPerPage, $page->getOffset($totalCount)])),
			$totalCount,
		);
	}

	/**
	 * @return list<TodoListRow>
	 */
	private function findRows(SqlLiteral $where, SqlLiteral $limit = new SqlLiteral('')): array
	{
		return array_map(
			$this->createRow(...),
			$this->database->query(
				'SELECT
					tc.' . TodoClientTableMap::COL_ID . ' AS id,
					tc.' . TodoClientTableMap::COL_TITLE . ' AS title,
					tc.' . TodoClientTableMap::COL_FAMILY_ID . ' AS family_id,
					f.' . FamilyTableMap::COL_SURNAME . ' AS family_surname,
					f.' . FamilyTableMap::COL_CLIENT_NUMBER . ' AS family_client_number,
					f.' . FamilyTableMap::COL_DELETED . ' AS family_deleted,
					tc.' . TodoClientTableMap::COL_BABYSITTER_ID . ' AS babysitter_id,
					o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS babysitter_surname,
					o.' . OpatrovatelkaTableMap::COL_CLIENT_NUMBER . ' AS babysitter_client_number,
					uf.' . UserTableMap::COL_ACRONYM . ' AS from_user_acronym,
					uf.' . UserTableMap::COL_COLOR . ' AS from_user_color,
					tc.' . TodoClientTableMap::COL_TODO_TO_USER_1 . ' AS to_user_1_id,
					u1.' . UserTableMap::COL_ACRONYM . ' AS to_user_1_acronym,
					u1.' . UserTableMap::COL_COLOR . ' AS to_user_1_color,
					tc.' . TodoClientTableMap::COL_TODO_TO_USER_2 . ' AS to_user_2_id,
					u2.' . UserTableMap::COL_ACRONYM . ' AS to_user_2_acronym,
					u2.' . UserTableMap::COL_COLOR . ' AS to_user_2_color,
					tc.' . TodoClientTableMap::COL_TODO_CREATED . ' AS date_created,
					tc.' . TodoClientTableMap::COL_TODO_DEADLINE . ' AS deadline,
					tc.' . TodoClientTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusTodoTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusTodoTableMap::COL_COLOR . ' AS status_color
				FROM ' . TodoClientTableMap::TABLE_NAME . ' tc
				LEFT JOIN ' . StatusTodoTableMap::TABLE_NAME . ' s ON s.' . StatusTodoTableMap::COL_ID . ' = tc.' . TodoClientTableMap::COL_STATUS . '
				LEFT JOIN ' . FamilyTableMap::TABLE_NAME . ' f ON f.' . FamilyTableMap::COL_ID . ' = tc.' . TodoClientTableMap::COL_FAMILY_ID . '
				LEFT JOIN ' . OpatrovatelkaTableMap::TABLE_NAME . ' o ON o.' . OpatrovatelkaTableMap::COL_ID . ' = tc.' . TodoClientTableMap::COL_BABYSITTER_ID . '
				LEFT JOIN ' . UserTableMap::TABLE_NAME . ' uf ON uf.' . UserTableMap::COL_ID . ' = tc.' . TodoClientTableMap::COL_TODO_FROM_USER . '
				LEFT JOIN ' . UserTableMap::TABLE_NAME . ' u1 ON u1.' . UserTableMap::COL_ID . ' = tc.' . TodoClientTableMap::COL_TODO_TO_USER_1 . '
				LEFT JOIN ' . UserTableMap::TABLE_NAME . ' u2 ON u2.' . UserTableMap::COL_ID . ' = tc.' . TodoClientTableMap::COL_TODO_TO_USER_2 . '
				WHERE ?
				ORDER BY tc.' . TodoClientTableMap::COL_ID . ' DESC
				?',
				$where,
				$limit,
			)->fetchAll(),
		);
	}

	private function createRow(Row $row): TodoListRow
	{
		return new TodoListRow(
			id: (int) $row->id,
			title: (string) $row->title,
			familyId: (int) $row->family_id,
			familySurname: (string) $row->family_surname,
			familyClientNumber: (string) $row->family_client_number,
			isFamilyDeleted: (int) $row->family_deleted === 1,
			babysitterId: (int) $row->babysitter_id,
			babysitterSurname: (string) $row->babysitter_surname,
			babysitterClientNumber: (string) $row->babysitter_client_number,
			fromUserAcronym: (string) $row->from_user_acronym,
			fromUserColor: (string) $row->from_user_color,
			toUser1Id: (int) $row->to_user_1_id,
			toUser1Acronym: (string) $row->to_user_1_acronym,
			toUser1Color: (string) $row->to_user_1_color,
			toUser2Id: (int) $row->to_user_2_id,
			toUser2Acronym: (string) $row->to_user_2_acronym,
			toUser2Color: (string) $row->to_user_2_color,
			dateCreated: $this->dateService->tryCreateFromDb((string) $row->date_created),
			deadline: $this->dateService->tryCreateFromDb((string) $row->deadline),
			statusId: (int) $row->status_id,
			statusLabel: (string) $row->status_label,
			statusColor: (string) $row->status_color,
		);
	}
}
