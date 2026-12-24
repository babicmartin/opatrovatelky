<?php declare(strict_types=1);

namespace App\Model\Enum\Audit;

use App\Model\Enum\LabelOptionsTrait;

/**
 * Events of the security log shown in the login log. The value is stored in the log and is the `event` parameter of the address.
 */
enum LoginEvent: string
{
	use LabelOptionsTrait;

	case SUCCESS = 'login_success';
	case FAILED = 'login_failed';
	case BLOCKED = 'login_blocked';
	case LIMIT_UNAVAILABLE = 'login_limit_unavailable';

	public function label(): string
	{
		return match ($this) {
			self::SUCCESS => 'Úspešné',
			self::FAILED => 'Neúspešné',
			self::BLOCKED => 'Blokované',
			self::LIMIT_UNAVAILABLE => 'Limit nedostupný',
		};
	}
}
