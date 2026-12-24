<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\Repository\SecurityLoginAttemptRepository;
use App\Model\Table\SecurityLoginAttemptTableMap;
use DateTimeImmutable;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class SecurityLoginAttemptRepositoryTest extends DatabaseTestCase
{
	public function testRecordsFailureAndFindsItByEmailAndByAddress(): void
	{
		$repository = $this->getContainer()->getByType(SecurityLoginAttemptRepository::class);
		$since = new DateTimeImmutable('-15 minutes');

		$repository->recordAttempt('test@example.com', '127.0.0.1', false, 'invalid_password');

		$byEmail = $repository->findFailureSummaryByEmail('test@example.com', $since);
		self::assertSame(1, $byEmail['failureCount']);
		self::assertIsString($byEmail['latestFailureAt']);

		$byAddress = $repository->findFailureSummaryByIpAddress('127.0.0.1', $since);
		self::assertSame(1, $byAddress['failureCount']);
		self::assertIsString($byAddress['latestFailureAt']);
	}

	public function testEmailAndAddressAreCountedSeparately(): void
	{
		$repository = $this->getContainer()->getByType(SecurityLoginAttemptRepository::class);
		$since = new DateTimeImmutable('-15 minutes');

		$repository->recordAttempt('first@example.com', '10.0.0.1', false, 'invalid_password');
		$repository->recordAttempt('first@example.com', '10.0.0.2', false, 'invalid_password');
		$repository->recordAttempt('second@example.com', '10.0.0.1', false, 'invalid_password');

		self::assertSame(2, $repository->findFailureSummaryByEmail('first@example.com', $since)['failureCount']);
		self::assertSame(1, $repository->findFailureSummaryByEmail('second@example.com', $since)['failureCount']);
		self::assertSame(2, $repository->findFailureSummaryByIpAddress('10.0.0.1', $since)['failureCount']);
		self::assertSame(1, $repository->findFailureSummaryByIpAddress('10.0.0.2', $since)['failureCount']);
		self::assertSame(0, $repository->findFailureSummaryByIpAddress('10.0.0.3', $since)['failureCount']);
	}

	public function testSuccessfulAttemptDoesNotCountAsFailure(): void
	{
		$repository = $this->getContainer()->getByType(SecurityLoginAttemptRepository::class);
		$since = new DateTimeImmutable('-15 minutes');

		$repository->recordAttempt('test@example.com', '127.0.0.1', true);

		$byEmail = $repository->findFailureSummaryByEmail('test@example.com', $since);
		self::assertSame(0, $byEmail['failureCount']);
		self::assertNull($byEmail['latestFailureAt']);
		self::assertSame(0, $repository->findFailureSummaryByIpAddress('127.0.0.1', $since)['failureCount']);
	}

	public function testFailuresOfOneDeviceAreCountedSeparatelyAndStillBelongToTheAccount(): void
	{
		$repository = $this->getContainer()->getByType(SecurityLoginAttemptRepository::class);
		$since = new DateTimeImmutable('-15 minutes');

		$repository->recordAttempt('test@example.com', '10.0.0.1', false, 'invalid_password', 'aaaa');
		$repository->recordAttempt('test@example.com', '10.0.0.1', false, 'invalid_password', 'bbbb');
		$repository->recordAttempt('test@example.com', '10.0.0.1', false, 'invalid_password');
		$repository->recordAttempt('other@example.com', '10.0.0.1', false, 'invalid_password', 'aaaa');

		$byDevice = $repository->findFailureSummaryByDevice('test@example.com', 'aaaa', $since);
		self::assertSame(1, $byDevice['failureCount']);
		self::assertIsString($byDevice['latestFailureAt']);
		self::assertSame(0, $repository->findFailureSummaryByDevice('test@example.com', '%', $since)['failureCount']);
		self::assertSame(3, $repository->findFailureSummaryByEmail('test@example.com', $since)['failureCount']);
	}

	public function testDeletesOnlyAttemptsOlderThanTheLimit(): void
	{
		$repository = $this->getContainer()->getByType(SecurityLoginAttemptRepository::class);
		foreach (['old-failure' => false, 'old-success' => true, 'recent-failure' => false, 'recent-success' => true] as $email => $success) {
			$repository->recordAttempt($email, '10.0.0.1', $success);
			$this->getDatabase()->table(SecurityLoginAttemptTableMap::TABLE_NAME)
				->where(SecurityLoginAttemptTableMap::COL_EMAIL, $email)
				->update([
					SecurityLoginAttemptTableMap::COL_CREATED_AT => new DateTimeImmutable(str_starts_with($email, 'old') ? '-31 days' : '-29 days'),
				]);
		}

		self::assertSame(2, $repository->deleteOlderThan(new DateTimeImmutable('-30 days')));
		self::assertSame(['recent-failure', 'recent-success'], array_values(
			$this->getDatabase()->table(SecurityLoginAttemptTableMap::TABLE_NAME)
				->order(SecurityLoginAttemptTableMap::COL_ID)
				->fetchPairs(SecurityLoginAttemptTableMap::COL_ID, SecurityLoginAttemptTableMap::COL_EMAIL),
		));
	}
}
