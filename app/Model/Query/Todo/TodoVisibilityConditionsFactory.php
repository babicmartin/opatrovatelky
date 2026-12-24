<?php declare(strict_types=1);

namespace App\Model\Query\Todo;

use App\Model\Query\SqlConditions;
use App\Model\Table\TodoClientTableMap;

/**
 * Which tasks a user may see: those they gave, those they work on and those that belong to nobody.
 * Both the lists and one record ask here, so they never differ.
 * The table `sn_todo_client` has the alias `tc`.
 */
final readonly class TodoVisibilityConditionsFactory
{
	private const string BELONGS_TO_NOBODY = '(tc.' . TodoClientTableMap::COL_TODO_FROM_USER . ' = 0'
		. ' AND tc.' . TodoClientTableMap::COL_TODO_TO_USER_1 . ' = 0'
		. ' AND tc.' . TodoClientTableMap::COL_TODO_TO_USER_2 . ' = 0)';

	public function create(TodoViewer $viewer): SqlConditions
	{
		$conditions = new SqlConditions();
		if ($viewer->canViewAll) {
			return $conditions;
		}

		// Zero in a column means nobody, so a missing user must not be compared as zero.
		if ($viewer->userId === null) {
			return $conditions->add(self::BELONGS_TO_NOBODY);
		}

		return $conditions->add(
			'(tc.' . TodoClientTableMap::COL_TODO_FROM_USER . ' = ?'
				. ' OR tc.' . TodoClientTableMap::COL_TODO_TO_USER_1 . ' = ?'
				. ' OR tc.' . TodoClientTableMap::COL_TODO_TO_USER_2 . ' = ?'
				. ' OR ' . self::BELONGS_TO_NOBODY . ')',
			$viewer->userId,
			$viewer->userId,
			$viewer->userId,
		);
	}
}
