<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\Repository\SecurityAuditLogRepository;
use App\Model\Table\SecurityAuditLogTableMap;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class SecurityAuditLogRepositoryTest extends DatabaseTestCase
{
	public function testLogEventStoresTheEvent(): void
	{
		$this->getContainer()->getByType(SecurityAuditLogRepository::class)->logEvent(
			'password_reset',
			5,
			'user@example.com',
			'127.0.0.1',
			'PHPUnit',
			['source' => 'test'],
		);

		$row = $this->getDatabase()->table(SecurityAuditLogTableMap::TABLE_NAME)->fetch();

		self::assertNotNull($row);
		self::assertSame('password_reset', $row->{SecurityAuditLogTableMap::COL_EVENT_TYPE});
		self::assertSame(5, $row->{SecurityAuditLogTableMap::COL_USER_ID});
		self::assertSame('user@example.com', $row->{SecurityAuditLogTableMap::COL_EMAIL});
		self::assertSame('127.0.0.1', $row->{SecurityAuditLogTableMap::COL_IP_ADDRESS});
		self::assertSame('PHPUnit', $row->{SecurityAuditLogTableMap::COL_USER_AGENT});
		self::assertSame('{"source":"test"}', $row->{SecurityAuditLogTableMap::COL_METADATA});
	}
}
