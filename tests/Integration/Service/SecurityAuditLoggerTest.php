<?php declare(strict_types=1);

namespace Tests\Integration\Service;

use App\Model\Repository\SecurityAuditLogRepository;
use App\Model\Security\SecurityAuditLogger;
use App\Model\Table\SecurityAuditLogTableMap;
use Nette\Database\Table\ActiveRow;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * The browser may send any bytes, but the event has to be stored (SEC-022).
 */
final class SecurityAuditLoggerTest extends DatabaseTestCase
{
	/** @return iterable<string, array{string, string}> */
	public static function userAgents(): iterable
	{
		yield 'ordinary' => ['Mozilla/5.0 (Windows NT 10.0)', 'Mozilla/5.0 (Windows NT 10.0)'];
		yield 'invalid UTF-8' => ["Mozilla \xC3\x28 \xFF end", 'Mozilla ?( ? end'];
		yield 'letter of two bytes on the limit' => [str_repeat('a', 511) . 'čč', str_repeat('a', 511) . 'č'];
	}

	#[DataProvider('userAgents')]
	public function testEventIsStoredWhateverTheBrowserSends(string $sent, string $stored): void
	{
		$this->createLogger($sent)->log('login_failed', null, 'user@example.test');

		self::assertSame($stored, $this->readEvent()->{SecurityAuditLogTableMap::COL_USER_AGENT});
	}

	public function testMetadataWithInvalidTextAreStored(): void
	{
		$this->createLogger('Mozilla/5.0')->log('login_failed', null, null, ['reason' => "broken \xFF text"]);

		self::assertSame(
			['reason' => "broken \u{FFFD} text"],
			json_decode((string) $this->readEvent()->{SecurityAuditLogTableMap::COL_METADATA}, true, flags: JSON_THROW_ON_ERROR),
		);
	}

	private function createLogger(string $userAgent): SecurityAuditLogger
	{
		return new SecurityAuditLogger(
			$this->getContainer()->getByType(SecurityAuditLogRepository::class),
			new Request(new UrlScript('https://opatrovatelky.local/'), headers: ['User-Agent' => $userAgent]),
			new NullLogger(),
		);
	}

	private function readEvent(): ActiveRow
	{
		$events = array_values($this->getDatabase()->table(SecurityAuditLogTableMap::TABLE_NAME)->fetchAll());
		self::assertCount(1, $events);

		return $events[0];
	}
}
