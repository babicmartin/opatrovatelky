<?php declare(strict_types=1);

namespace App\Model\Enum\Turnus;

/**
 * IDs from sn_status_fa. A turnus without an invoice status has 0, which is no case here.
 */
enum InvoiceStatus: int
{
	case TO_ISSUE = 1;
	case TO_REMIND = 2;
	case PAID = 3;
	case SENT = 4;
	case CANCELLED = 5;
	case PARTIALLY_PAID = 6;

	/**
	 * The client already has the invoice and has not paid all of it.
	 */
	public function isAwaitingPayment(): bool
	{
		return match ($this) {
			self::TO_REMIND, self::SENT, self::PARTIALLY_PAID => true,
			self::TO_ISSUE, self::PAID, self::CANCELLED => false,
		};
	}
}
