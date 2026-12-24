<?php declare(strict_types=1);

namespace App\Model\Query\Turnus;

use App\Model\DTO\Turnus\UnpaidInvoiceRow;
use App\Model\Enum\Turnus\InvoiceStatus;
use App\Model\Enum\Turnus\TurnusStatus;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusFaTableMap;
use App\Model\Table\TurnusTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

/**
 * Overview of invoices to collect on the home page. It has a rule of its own, taken over from the old CRM:
 * turnuses of tradesmen in every country. The highlighted rows of the lists follow TurnusInvoicePaymentStatusService.
 */
final readonly class UnpaidInvoiceQuery
{
	/** ID from sn_select_working_status. */
	private const int TRADESMAN = 2;

	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * @return list<UnpaidInvoiceRow> the newest turnus first; cancelled, deleted and those without a person are left out
	 */
	public function find(): array
	{
		return array_map(
			static fn (Row $row): UnpaidInvoiceRow => new UnpaidInvoiceRow(
				turnusId: (int) $row->id,
				babysitterName: (string) ($row->babysitter_surname ?: $row->babysitter_name),
				preinvoiceNumber: (string) $row->preinvoice_number,
				statusLabel: (string) $row->status_label,
				statusColor: (string) $row->status_color,
			),
			$this->database->query(
				'SELECT
					t.' . TurnusTableMap::COL_ID . ' AS id,
					o.' . OpatrovatelkaTableMap::COL_NAME . ' AS babysitter_name,
					o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS babysitter_surname,
					t.' . TurnusTableMap::COL_PREINVOICE_NUMBER . ' AS preinvoice_number,
					i.' . StatusFaTableMap::COL_STATUS . ' AS status_label,
					i.' . StatusFaTableMap::COL_COLOR . ' AS status_color
				FROM ' . TurnusTableMap::TABLE_NAME . ' t
				INNER JOIN ' . OpatrovatelkaTableMap::TABLE_NAME . ' o ON o.' . OpatrovatelkaTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_BABYSITTER_ID . '
				LEFT JOIN ' . StatusFaTableMap::TABLE_NAME . ' i ON i.' . StatusFaTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_INVOICE_STATUS . '
				WHERE t.' . TurnusTableMap::COL_DELETED . ' = 0
					AND t.' . TurnusTableMap::COL_INVOICE_STATUS . ' NOT IN (?, ?)
					AND t.' . TurnusTableMap::COL_WORKING_STATUS . ' = ?
					AND t.' . TurnusTableMap::COL_STATUS . ' < ?
				ORDER BY t.' . TurnusTableMap::COL_ID . ' DESC',
				InvoiceStatus::PAID->value,
				InvoiceStatus::CANCELLED->value,
				self::TRADESMAN,
				TurnusStatus::STORNO,
			)->fetchAll(),
		);
	}
}
