<?php declare(strict_types=1);

namespace App\Model\Security;

use App\Model\Repository\SecurityLoginAttemptRepository;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;

final class LoginRateLimiter
{
	/** Failed attempts on one account, from any address. */
	private const int MAX_ACCOUNT_FAILURES = 10;

	/** Failed attempts on one account from a browser its owner has already signed in from, see KnownDeviceCookie. */
	private const int MAX_DEVICE_FAILURES = 10;

	/**
	 * Failed attempts from one address, on any account. Higher than the account limit,
	 * so one person's mistakes do not lock out colleagues behind the same address.
	 */
	private const int MAX_IP_FAILURES = 30;
	private const string WINDOW_MODIFIER = '-15 minutes';
	private const string BLOCK_MODIFIER = '+10 minutes';

	/** The limits look 15 minutes back; who signed in and when stays in the security audit log. */
	private const string KEEP_MODIFIER = '-30 days';

	/** Width of security_login_attempts.email; a longer value would not be stored, so the attempt would not count. */
	private const int MAX_EMAIL_LENGTH = 190;

	public function __construct(
		private readonly SecurityLoginAttemptRepository $loginAttemptRepository,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * A known browser is limited by its own failures only. Wrong passwords sent by somebody else, even from
	 * the same office address, would otherwise lock the owner out of the account.
	 *
	 * @param string|null $deviceId verified by KnownDeviceCookie for this very e-mail
	 * @throws LoginRateLimitUnavailableException when the attempts cannot be read
	 */
	public function getBlockedUntil(string $email, string $ipAddress, ?string $deviceId = null): ?DateTimeImmutable
	{
		$since = new DateTimeImmutable(self::WINDOW_MODIFIER);

		try {
			if ($deviceId !== null) {
				return $this->resolveBlockedUntil(
					$this->loginAttemptRepository->findFailureSummaryByDevice($this->normalizeEmail($email), $deviceId, $since),
					self::MAX_DEVICE_FAILURES,
				);
			}

			$accountSummary = $this->loginAttemptRepository->findFailureSummaryByEmail($this->normalizeEmail($email), $since);
			$ipSummary = $this->loginAttemptRepository->findFailureSummaryByIpAddress($this->normalizeIpAddress($ipAddress), $since);
		} catch (\Throwable $exception) {
			$this->logger->error('Login rate limit check failed: ' . $exception->getMessage());
			throw new LoginRateLimitUnavailableException('Login attempts could not be read.', 0, $exception);
		}

		$accountBlockedUntil = $this->resolveBlockedUntil($accountSummary, self::MAX_ACCOUNT_FAILURES);
		$ipBlockedUntil = $this->resolveBlockedUntil($ipSummary, self::MAX_IP_FAILURES);

		if ($accountBlockedUntil === null || $ipBlockedUntil === null) {
			return $accountBlockedUntil ?? $ipBlockedUntil;
		}

		return max($accountBlockedUntil, $ipBlockedUntil);
	}

	/**
	 * @throws LoginRateLimitUnavailableException when the attempt cannot be stored
	 */
	public function recordSuccess(string $email, string $ipAddress): void
	{
		$this->recordAttempt($email, $ipAddress, true, null);
		$this->deleteExpiredAttempts();
	}

	/**
	 * @throws LoginRateLimitUnavailableException when the attempt cannot be stored
	 */
	public function recordFailure(string $email, string $ipAddress, string $failureReason, ?string $deviceId = null): void
	{
		$this->recordAttempt($email, $ipAddress, false, $failureReason, $deviceId);
	}

	public function normalizeEmail(string $email): string
	{
		return mb_substr(strtolower(trim($email)), 0, self::MAX_EMAIL_LENGTH);
	}

	/**
	 * @param array{failureCount:int,latestFailureAt:?string} $summary
	 */
	private function resolveBlockedUntil(array $summary, int $maxFailures): ?DateTimeImmutable
	{
		if ($summary['failureCount'] < $maxFailures || $summary['latestFailureAt'] === null) {
			return null;
		}

		$latestFailureAt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $summary['latestFailureAt']);
		if (!$latestFailureAt instanceof DateTimeImmutable) {
			return null;
		}

		$blockedUntil = $latestFailureAt->modify(self::BLOCK_MODIFIER);
		return $blockedUntil > new DateTimeImmutable() ? $blockedUntil : null;
	}

	private function normalizeIpAddress(string $ipAddress): string
	{
		$ipAddress = trim($ipAddress);
		return $ipAddress !== '' ? $ipAddress : 'unknown';
	}

	private function recordAttempt(
		string $email,
		string $ipAddress,
		bool $success,
		?string $failureReason,
		?string $deviceId = null,
	): void
	{
		try {
			$this->loginAttemptRepository->recordAttempt(
				$this->normalizeEmail($email),
				$this->normalizeIpAddress($ipAddress),
				$success,
				$failureReason,
				$deviceId,
			);
		} catch (\Throwable $exception) {
			$this->logger->error('Login attempt logging failed: ' . $exception->getMessage());
			throw new LoginRateLimitUnavailableException('Login attempt could not be stored.', 0, $exception);
		}
	}

	/**
	 * The application has no cron, old attempts are therefore deleted during a successful login.
	 * They no longer count, so a failure here must not stop the login.
	 */
	private function deleteExpiredAttempts(): void
	{
		try {
			$this->loginAttemptRepository->deleteOlderThan(new DateTimeImmutable(self::KEEP_MODIFIER));
		} catch (\Throwable $exception) {
			$this->logger->error('Expired login attempts could not be deleted: ' . $exception->getMessage());
		}
	}
}
