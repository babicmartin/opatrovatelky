<?php declare(strict_types=1);

namespace App\Model\Service\Turnus;

use App\Model\Enum\Turnus\TurnusStatus;

/**
 * The only rule for a turnus highlighted as "unpaid invoice": the turnus list, the home page,
 * the card of a family and the card of a babysitter all ask here.
 */
final class TurnusInvoicePaymentStatusService
{
	/** IDs from sn_status_fa; an invoice without a status (0) is unpaid. */
	private const array PAID_INVOICE_STATUSES = [3, 5];
	/** A turnus without a status (0) is not agreed yet. */
	private const array IGNORED_TURNUS_STATUSES = [0, TurnusStatus::STORNO];
	/** Cards of sn_opatrovatelky whose turnuses are never highlighted, taken over from the old CRM. */
	private const array IGNORED_BABYSITTERS = [21, 22, 23, 107, 111, 358];
	/** IDs from sn_country: Germany and Austria. */
	private const array INVOICED_COUNTRIES = [2, 3];

	/**
	 * Four IDs in a row are easy to swap, so call it with named arguments.
	 */
	public function isInvoiceUnpaid(int $invoiceStatusId, int $turnusStatusId, int $babysitterId, int $familyCountryId): bool
	{
		return !in_array($invoiceStatusId, self::PAID_INVOICE_STATUSES, true)
			&& !in_array($turnusStatusId, self::IGNORED_TURNUS_STATUSES, true)
			&& !in_array($babysitterId, self::IGNORED_BABYSITTERS, true)
			&& in_array($familyCountryId, self::INVOICED_COUNTRIES, true);
	}
}
