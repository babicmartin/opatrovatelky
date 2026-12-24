<?php declare(strict_types=1);

namespace App\Model\Query\User;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\UserTableMap;
use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;

/**
 * Users a record may be assigned to: everyone below the administrator, ordered by surname.
 * Both the offer in forms and the absence calendar ask here, so they never differ.
 */
final readonly class AssignableUserSelectionFactory
{
	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * @return Selection<ActiveRow>
	 */
	public function create(): Selection
	{
		return $this->database->table(UserTableMap::TABLE_NAME)
			->where(UserTableMap::COL_PERMISSION . ' < ?', UserRole::ADMIN->getPermissionId())
			->order(UserTableMap::COL_SECOND_NAME . ' ASC');
	}
}
