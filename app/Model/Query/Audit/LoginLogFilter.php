<?php declare(strict_types=1);

namespace App\Model\Query\Audit;

use App\Model\Enum\Audit\LoginEvent;
use DateTimeImmutable;

/**
 * Filter of the login log; null means the filter is not set.
 */
final readonly class LoginLogFilter
{
	/**
	 * @param ?string $text part of the e-mail, IP address, browser or name
	 */
	public function __construct(
		public ?LoginEvent $event = null,
		public ?int $userId = null,
		public ?DateTimeImmutable $dateFrom = null,
		public ?DateTimeImmutable $dateTo = null,
		public ?string $ipAddress = null,
		public ?string $text = null,
	) {
	}
}
