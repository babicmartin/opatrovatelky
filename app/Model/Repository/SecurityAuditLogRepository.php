<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Table\SecurityAuditLogTableMap;

final class SecurityAuditLogRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return SecurityAuditLogTableMap::TABLE_NAME;
	}

	/**
	 * @param array<string, mixed>|null $metadata
	 */
	public function logEvent(
		string $eventType,
		?int $userId,
		?string $email,
		?string $ipAddress,
		?string $userAgent,
		?array $metadata = null,
	): void {
		$metadataJson = $metadata !== null ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) : null;
		if ($metadataJson === false) {
			$metadataJson = null;
		}

		$this->insert([
			SecurityAuditLogTableMap::COL_USER_ID => $userId,
			SecurityAuditLogTableMap::COL_EVENT_TYPE => $this->fitColumn($eventType, 80),
			SecurityAuditLogTableMap::COL_EMAIL => $email !== null ? $this->fitColumn($email, 190) : null,
			SecurityAuditLogTableMap::COL_IP_ADDRESS => $ipAddress !== null ? $this->fitColumn($ipAddress, 45) : null,
			SecurityAuditLogTableMap::COL_USER_AGENT => $userAgent !== null ? $this->fitColumn($userAgent, 512) : null,
			SecurityAuditLogTableMap::COL_METADATA => $metadataJson,
		]);
	}

	/**
	 * The browser may send any bytes. Invalid UTF-8, or a character cut in half, would make the database
	 * refuse the whole event, so nobody would learn about it.
	 */
	private function fitColumn(string $value, int $length): string
	{
		return mb_substr(mb_scrub($value, 'UTF-8'), 0, $length, 'UTF-8');
	}
}
