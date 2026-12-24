<?php declare(strict_types=1);

namespace App\Model\Query\Audit;

use App\Model\Enum\Audit\LoginEvent;
use App\Model\Query\SqlConditions;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\SecurityAuditLogTableMap;
use App\Model\Table\UserTableMap;
use Nette\Database\Explorer;

/**
 * Users offered in the filters of the logs: only those with at least one record there.
 */
final readonly class AuditUserQuery
{
	use AuditUserTrait;

	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * @return array<int, string>
	 */
	public function findChangeLogUsers(): array
	{
		return $this->findUsers(ChangeLogTableMap::TABLE_NAME, ChangeLogTableMap::COL_USER_ID, new SqlConditions());
	}

	/**
	 * @return array<int, string>
	 */
	public function findLoginUsers(): array
	{
		return $this->findUsers(
			SecurityAuditLogTableMap::TABLE_NAME,
			SecurityAuditLogTableMap::COL_USER_ID,
			(new SqlConditions())->add('l.' . SecurityAuditLogTableMap::COL_EVENT_TYPE . ' IN (?)', array_column(LoginEvent::cases(), 'value')),
		);
	}

	/**
	 * @param literal-string $table
	 * @param literal-string $userColumn
	 * @param SqlConditions $conditions which records count; the log has the alias `l`
	 * @return array<int, string>
	 */
	private function findUsers(string $table, string $userColumn, SqlConditions $conditions): array
	{
		$rows = $this->database->query(
			'SELECT DISTINCT
				u.' . UserTableMap::COL_ID . ' AS id,' . self::USER_COLUMNS . '
			FROM ' . $table . ' l
			INNER JOIN ' . UserTableMap::TABLE_NAME . ' u ON u.' . UserTableMap::COL_ID . ' = l.' . $userColumn . '
			WHERE ?
			ORDER BY u.' . UserTableMap::COL_SECOND_NAME . ' ASC, u.' . UserTableMap::COL_NAME . ' ASC',
			$conditions->toLiteral(),
		)->fetchAll();

		$options = [];
		foreach ($rows as $row) {
			$options[(int) $row->id] = $this->readUserName($row) ?: 'Používateľ #' . $row->id;
		}

		return $options;
	}
}
