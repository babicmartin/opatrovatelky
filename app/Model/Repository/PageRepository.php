<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Table\PageTableMap;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;

class PageRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return PageTableMap::TABLE_NAME;
	}

	/**
	 * Top-level menu rows in display order. Who may see a row is decided by the menu control
	 * from the role's permissions; the `permission` column is not read.
	 *
	 * @return Selection<ActiveRow>
	 */
	public function findMenuItems(): Selection
	{
		return $this->findAll()
			->where(PageTableMap::COL_ACTIVE, 1)
			->where(PageTableMap::COL_PARENT, 0)
			->where(PageTableMap::COL_POSITION . ' > ?', 0)
			->where(PageTableMap::COL_IN_MENU, 1)
			->order(PageTableMap::COL_POSITION . ' ASC');
	}
}
