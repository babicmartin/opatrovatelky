<?php declare(strict_types=1);

namespace App\Model\Query\Audit;

use App\Model\DTO\Audit\LoginLogRow;
use App\Model\Enum\Audit\LoginEvent;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Query\SqlConditions;
use App\Model\Table\SecurityAuditLogTableMap;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class LoginLogQuery
{
	use AuditUserTrait;

	private const string SOURCE = '
			FROM ' . SecurityAuditLogTableMap::TABLE_NAME . ' l
			LEFT JOIN ' . UserTableMap::TABLE_NAME . ' u ON u.' . UserTableMap::COL_ID . ' = l.' . SecurityAuditLogTableMap::COL_USER_ID . '
			WHERE ?';

	public function __construct(
		private Explorer $database,
		private DateService $dateService,
	) {
	}

	/**
	 * Attempts to log in, the newest first; other events of the security log are left out. A page past the end shows the last one.
	 *
	 * @return PagedResult<LoginLogRow>
	 */
	public function find(LoginLogFilter $filter, PageRequest $page): PagedResult
	{
		$where = $this->createConditions($filter)->toLiteral();
		$totalCount = (int) $this->database->query('SELECT COUNT(*)' . self::SOURCE, $where)->fetchField();

		$rows = $this->database->query(
			'SELECT
				l.' . SecurityAuditLogTableMap::COL_ID . ' AS id,
				l.' . SecurityAuditLogTableMap::COL_CREATED_AT . ' AS created_at,
				l.' . SecurityAuditLogTableMap::COL_EVENT_TYPE . ' AS event_type,
				l.' . SecurityAuditLogTableMap::COL_EMAIL . ' AS email,
				l.' . SecurityAuditLogTableMap::COL_IP_ADDRESS . ' AS ip_address,
				l.' . SecurityAuditLogTableMap::COL_USER_AGENT . ' AS user_agent,' . self::USER_COLUMNS . self::SOURCE . '
			ORDER BY l.' . SecurityAuditLogTableMap::COL_ID . ' DESC
			LIMIT ? OFFSET ?',
			$where,
			$page->itemsPerPage,
			$page->getOffset($totalCount),
		)->fetchAll();

		return new PagedResult(array_map($this->createRow(...), $rows), $totalCount);
	}

	private function createConditions(LoginLogFilter $filter): SqlConditions
	{
		return (new SqlConditions())
			->add('l.' . SecurityAuditLogTableMap::COL_EVENT_TYPE . ' IN (?)', array_column(LoginEvent::cases(), 'value'))
			->equalIfSet('l.' . SecurityAuditLogTableMap::COL_EVENT_TYPE, $filter->event?->value)
			->equalIfSet('l.' . SecurityAuditLogTableMap::COL_USER_ID, $filter->userId)
			->betweenDaysIfSet('l.' . SecurityAuditLogTableMap::COL_CREATED_AT, $filter->dateFrom, $filter->dateTo)
			->containsIfSet(['l.' . SecurityAuditLogTableMap::COL_IP_ADDRESS], $filter->ipAddress)
			->containsIfSet([
				'l.' . SecurityAuditLogTableMap::COL_EMAIL,
				'l.' . SecurityAuditLogTableMap::COL_IP_ADDRESS,
				'l.' . SecurityAuditLogTableMap::COL_USER_AGENT,
				'u.' . UserTableMap::COL_NAME,
				'u.' . UserTableMap::COL_SECOND_NAME,
				'u.' . UserTableMap::COL_EMAIL,
				'u.' . UserTableMap::COL_ACRONYM,
			], $filter->text);
	}

	private function createRow(Row $row): LoginLogRow
	{
		return new LoginLogRow(
			id: (int) $row->id,
			createdAt: $this->dateService->tryCreateFromDb((string) $row->created_at),
			event: LoginEvent::from($row->event_type),
			userName: $this->readUserName($row) ?: (string) $row->email,
			email: (string) $row->email,
			ipAddress: (string) $row->ip_address,
			userAgent: (string) $row->user_agent,
		);
	}
}
