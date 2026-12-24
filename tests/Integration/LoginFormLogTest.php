<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Form\DTO\Login\LoginForm\LoginFormDTO;
use App\Model\Table\SecurityAuditLogTableMap;
use App\Model\Table\UserTableMap;
use App\UI\Login\Control\Login\LoginFormFactory;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * Who tried to sign in belongs to the security audit log. The application log is a plain file, so it holds no e-mails
 * and is not kept forever.
 */
final class LoginFormLogTest extends DatabaseTestCase
{
	private const string Email = 'logged@example.test';
	private const string Password = 'log-test-password';

	public function testRefusedLoginsAreLoggedWithoutTheEmail(): void
	{
		TestDatabase::createUser([
			UserTableMap::COL_EMAIL => self::Email,
			UserTableMap::COL_PASSWORD => password_hash(self::Password, PASSWORD_BCRYPT, ['cost' => 4]),
			UserTableMap::COL_ACTIVE => 0,
		]);
		$logger = $this->getContainer()->getByType(Logger::class);
		$log = new TestHandler();
		$logger->pushHandler($log);

		try {
			// The first ten are refused because of the inactive account, the last one by the rate limit.
			for ($attempt = 1; $attempt <= 11; $attempt++) {
				$factory = $this->getContainer()->getByType(LoginFormFactory::class);
				$factory->onSuccess($factory->create(), new LoginFormDTO(self::Email, self::Password));
			}
		} finally {
			$logger->popHandler();
		}

		self::assertTrue($log->hasWarning('Login rejected: inactive account.'));
		self::assertTrue($log->hasWarning('Login failed.'));
		self::assertTrue($log->hasWarning('Login blocked by rate limit.'));
		foreach ($log->getRecords() as $record) {
			self::assertStringNotContainsString(self::Email, (string) json_encode($record->toArray(), JSON_UNESCAPED_SLASHES));
		}
		self::assertSame(11, $this->getDatabase()->table(SecurityAuditLogTableMap::TABLE_NAME)
			->where(SecurityAuditLogTableMap::COL_EMAIL, self::Email)->count('*'));
	}

	public function testApplicationLogIsSplitByDaySoOldFilesCanBeDeleted(): void
	{
		$handlers = $this->getContainer()->getByType(Logger::class)->getHandlers();

		self::assertCount(1, $handlers);
		self::assertInstanceOf(RotatingFileHandler::class, $handlers[0]);
	}
}
