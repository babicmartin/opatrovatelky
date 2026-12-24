<?php declare(strict_types=1);

namespace App\Model\DTO\Audit;

use App\Model\Enum\Audit\LoginEvent;
use DateTimeImmutable;

/**
 * Row of the login log.
 */
final readonly class LoginLogRow
{
	/**
	 * @param string $userName name of the account, otherwise the e-mail typed at login
	 */
	public function __construct(
		public int $id,
		public ?DateTimeImmutable $createdAt,
		public LoginEvent $event,
		public string $userName,
		public string $email,
		public string $ipAddress,
		public string $userAgent,
	) {
	}
}
