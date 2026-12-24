<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Table\SecurityLoginAttemptTableMap;
use DateTimeImmutable;

final class SecurityLoginAttemptRepository extends BaseRepository
{
	private const string DEVICE_SEPARATOR = ':';

	protected function getTableName(): string
	{
		return SecurityLoginAttemptTableMap::TABLE_NAME;
	}

	/**
	 * @param string|null $deviceId known browser the failed attempt came from, stored behind the reason of the failure
	 */
	public function recordAttempt(
		string $email,
		string $ipAddress,
		bool $success,
		?string $failureReason = null,
		?string $deviceId = null,
	): void
	{
		$this->insert([
			SecurityLoginAttemptTableMap::COL_EMAIL => $email,
			SecurityLoginAttemptTableMap::COL_IP_ADDRESS => $ipAddress,
			SecurityLoginAttemptTableMap::COL_SUCCESS => $success ? 1 : 0,
			SecurityLoginAttemptTableMap::COL_FAILURE_REASON => $deviceId === null ? $failureReason : $failureReason . self::DEVICE_SEPARATOR . $deviceId,
		]);
	}

	/**
	 * Failed attempts on one account, whatever address they came from.
	 * @return array{failureCount:int,latestFailureAt:?string}
	 */
	public function findFailureSummaryByEmail(string $email, DateTimeImmutable $since): array
	{
		return $this->findFailureSummary([SecurityLoginAttemptTableMap::COL_EMAIL => $email], $since);
	}

	/**
	 * Failed attempts from one address, whatever account they aimed at.
	 * @return array{failureCount:int,latestFailureAt:?string}
	 */
	public function findFailureSummaryByIpAddress(string $ipAddress, DateTimeImmutable $since): array
	{
		return $this->findFailureSummary([SecurityLoginAttemptTableMap::COL_IP_ADDRESS => $ipAddress], $since);
	}

	/**
	 * Failed attempts on one account from one known browser.
	 * @return array{failureCount:int,latestFailureAt:?string}
	 */
	public function findFailureSummaryByDevice(string $email, string $deviceId, DateTimeImmutable $since): array
	{
		return $this->findFailureSummary([
			SecurityLoginAttemptTableMap::COL_EMAIL => $email,
			SecurityLoginAttemptTableMap::COL_FAILURE_REASON . ' LIKE' => '%' . self::DEVICE_SEPARATOR . addcslashes($deviceId, '%_\\'),
		], $since);
	}

	public function deleteOlderThan(DateTimeImmutable $before): int
	{
		return $this->findAll()
			// Both values, so the index on success and created_at can be used.
			->where(SecurityLoginAttemptTableMap::COL_SUCCESS, [0, 1])
			->where(SecurityLoginAttemptTableMap::COL_CREATED_AT . ' < ?', $before)
			->delete();
	}

	/**
	 * @param non-empty-array<string, string> $conditions
	 * @return array{failureCount:int,latestFailureAt:?string}
	 */
	private function findFailureSummary(array $conditions, DateTimeImmutable $since): array
	{
		$row = $this->database->query(
			'SELECT COUNT(*) AS failure_count, MAX(' . SecurityLoginAttemptTableMap::COL_CREATED_AT . ') AS latest_failure_at
			FROM ' . SecurityLoginAttemptTableMap::TABLE_NAME . '
			WHERE ' . SecurityLoginAttemptTableMap::COL_SUCCESS . ' = 0
				AND ' . SecurityLoginAttemptTableMap::COL_CREATED_AT . ' >= ?
				AND ?and',
			$since->format('Y-m-d H:i:s'),
			$conditions,
		)->fetch();

		if (!$row) {
			return [
				'failureCount' => 0,
				'latestFailureAt' => null,
			];
		}

		return [
			'failureCount' => (int) ($row->failure_count ?? 0),
			'latestFailureAt' => $row->latest_failure_at !== null ? (string) $row->latest_failure_at : null,
		];
	}
}
