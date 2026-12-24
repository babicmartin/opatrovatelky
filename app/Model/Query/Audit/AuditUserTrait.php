<?php declare(strict_types=1);

namespace App\Model\Query\Audit;

use App\Model\Table\UserTableMap;
use Nette\Database\Row;

/**
 * User written in a log. The table of users has the alias `u`.
 */
trait AuditUserTrait
{
	private const string USER_COLUMNS = '
				u.' . UserTableMap::COL_NAME . ' AS user_name,
				u.' . UserTableMap::COL_SECOND_NAME . ' AS user_second_name,
				u.' . UserTableMap::COL_EMAIL . ' AS user_email,
				u.' . UserTableMap::COL_ACRONYM . ' AS user_acronym';

	/**
	 * Name, otherwise the e-mail or the acronym; '' for a record without a user.
	 */
	private function readUserName(Row $row): string
	{
		return trim($row->user_name . ' ' . $row->user_second_name)
			?: (string) $row->user_email
			?: (string) $row->user_acronym;
	}
}
