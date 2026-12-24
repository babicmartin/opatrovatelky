<?php declare(strict_types=1);

namespace App\Model\Security;

use App\Model\Table\UserTableMap;
use Nette\Database\Explorer;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Psr\Clock\ClockInterface;

/**
 * Marks a browser in which somebody has already signed in to an account.
 *
 * Anyone who knows a colleague's e-mail can lock the account by sending wrong passwords. A known browser therefore has
 * its own count of failed logins (LoginRateLimiter), so the owner of the account can still sign in from it.
 * The cookie does not replace the password, it only says which count applies.
 *
 * It is signed with the stored password hash of the account, which never leaves the server. A password change
 * therefore invalidates it. MEDIA_COOKIE_SECRET must not be used here: every employee has its value in a cookie.
 */
final readonly class KnownDeviceCookie
{
	public const string Name = 'crm_device';
	private const string Lifetime = '+30 days';

	public function __construct(
		private Explorer $database,
		private IRequest $request,
		private IResponse $response,
		private ClockInterface $clock,
	) {
	}

	public function issue(int $userId): void
	{
		$account = $this->findAccount($userId);
		if ($account === null) {
			return;
		}

		$expiresAt = $this->clock->now()->modify(self::Lifetime);
		$payload = $userId . '.' . $expiresAt->getTimestamp() . '.' . bin2hex(random_bytes(16));
		$this->response->setCookie(
			self::Name,
			$payload . '.' . $this->sign($payload, $account['passwordHash']),
			$expiresAt,
			$this->request->getUrl()->getBasePath(),
			httpOnly: true,
		);
	}

	/**
	 * @return string|null ID of this browser, null when nobody has signed in to the account with this e-mail here
	 */
	public function findDeviceId(string $email): ?string
	{
		$cookie = $this->request->getCookie(self::Name);
		if (!is_string($cookie) || !preg_match('~^((\d{1,10})\.(\d{1,12})\.([0-9a-f]{32}))\.([0-9a-f]{64})$~D', $cookie, $matches)) {
			return null;
		}

		[, $payload, $userId, $expiresAt, $deviceId, $signature] = $matches;
		if ((int) $expiresAt <= $this->clock->now()->getTimestamp()) {
			return null;
		}

		$account = $this->findAccount((int) $userId);
		if (
			$account === null
			|| !hash_equals($this->sign($payload, $account['passwordHash']), $signature)
			|| $this->normalizeEmail($account['email']) !== $this->normalizeEmail($email)
		) {
			return null;
		}

		return $deviceId;
	}

	/**
	 * @return array{email: string, passwordHash: non-empty-string}|null
	 */
	private function findAccount(int $userId): ?array
	{
		$user = $this->database->table(UserTableMap::TABLE_NAME)->get($userId);
		$passwordHash = (string) $user?->{UserTableMap::COL_PASSWORD};
		// With an empty key anybody could compute the signature.
		if ($user === null || $passwordHash === '') {
			return null;
		}

		return ['email' => (string) $user->{UserTableMap::COL_EMAIL}, 'passwordHash' => $passwordHash];
	}

	private function sign(string $payload, #[\SensitiveParameter] string $passwordHash): string
	{
		return hash_hmac('sha256', self::Name . '|' . $payload, $passwordHash);
	}

	private function normalizeEmail(string $email): string
	{
		return mb_strtolower(trim($email));
	}
}
