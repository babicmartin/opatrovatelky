<?php declare(strict_types=1);

namespace App\Model\Query\User;

use App\Model\DTO\User\CalendarUserRow;
use App\Model\DTO\User\UserListRow;
use App\Model\Table\PermissionTableMap;
use App\Model\Table\UserTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;
use Nette\Database\Table\ActiveRow;

/**
 * Lists of users. The password and the session version are never read here.
 */
final readonly class UserListQuery
{
	public function __construct(
		private Explorer $database,
		private AssignableUserSelectionFactory $assignableUserSelectionFactory,
	) {
	}

	/**
	 * Every account, the newest first, inactive ones and administrators included.
	 *
	 * @return list<UserListRow>
	 */
	public function find(): array
	{
		return array_map(
			static fn (Row $row): UserListRow => new UserListRow(
				id: (int) $row->id,
				name: trim($row->name . ' ' . $row->second_name),
				acronym: (string) $row->acronym,
				email: (string) $row->email,
				color: (string) $row->color,
				image: (string) $row->image,
				permissionId: (int) $row->permission_id,
				permissionName: (string) $row->permission_name,
				isActive: (int) $row->active === 1,
			),
			$this->database->query(
				'SELECT
					u.' . UserTableMap::COL_ID . ' AS id,
					u.' . UserTableMap::COL_NAME . ' AS name,
					u.' . UserTableMap::COL_SECOND_NAME . ' AS second_name,
					u.' . UserTableMap::COL_ACRONYM . ' AS acronym,
					u.' . UserTableMap::COL_EMAIL . ' AS email,
					u.' . UserTableMap::COL_COLOR . ' AS color,
					u.' . UserTableMap::COL_IMAGE . ' AS image,
					u.' . UserTableMap::COL_PERMISSION . ' AS permission_id,
					p.' . PermissionTableMap::COL_NAME . ' AS permission_name,
					u.' . UserTableMap::COL_ACTIVE . ' AS active
				FROM ' . UserTableMap::TABLE_NAME . ' u
				LEFT JOIN ' . PermissionTableMap::TABLE_NAME . ' p ON p.' . PermissionTableMap::COL_PERMISSION . ' = u.' . UserTableMap::COL_PERMISSION . '
				ORDER BY u.' . UserTableMap::COL_ID . ' DESC',
			)->fetchAll(),
		);
	}

	/**
	 * Columns of the absence calendar: active assignable users, plus the assignable ones named in $extraUserIds
	 * (somebody with a record who was deactivated since).
	 *
	 * @param list<int> $extraUserIds
	 * @return list<CalendarUserRow>
	 */
	public function findForCalendar(array $extraUserIds = []): array
	{
		return array_values(array_map(
			static fn (ActiveRow $row): CalendarUserRow => new CalendarUserRow(
				id: (int) $row->{UserTableMap::COL_ID},
				name: trim($row->{UserTableMap::COL_NAME} . ' ' . $row->{UserTableMap::COL_SECOND_NAME}),
				color: (string) $row->{UserTableMap::COL_COLOR},
				image: (string) $row->{UserTableMap::COL_IMAGE},
			),
			$this->assignableUserSelectionFactory->create()
				->select(implode(', ', [
					UserTableMap::COL_ID,
					UserTableMap::COL_NAME,
					UserTableMap::COL_SECOND_NAME,
					UserTableMap::COL_COLOR,
					UserTableMap::COL_IMAGE,
				]))
				->whereOr([
					UserTableMap::COL_ACTIVE => 1,
					UserTableMap::COL_ID => $extraUserIds,
				])
				->fetchAll(),
		));
	}
}
