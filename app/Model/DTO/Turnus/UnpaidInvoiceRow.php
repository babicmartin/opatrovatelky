<?php declare(strict_types=1);

namespace App\Model\DTO\Turnus;

/**
 * Turnus with an unpaid invoice, on the home page.
 */
final readonly class UnpaidInvoiceRow
{
	/**
	 * @param string $babysitterName surname, or the first name when the surname is not filled in
	 */
	public function __construct(
		public int $turnusId,
		public string $babysitterName,
		public string $preinvoiceNumber,
		public string $statusLabel,
		public string $statusColor,
	) {
	}
}
