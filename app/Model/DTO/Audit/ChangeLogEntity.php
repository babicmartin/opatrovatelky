<?php declare(strict_types=1);

namespace App\Model\DTO\Audit;

use App\Model\Enum\Audit\ChangeLogEntityType;

/**
 * Record a change belongs to, the way the log names it today. A document stands for its owner.
 */
final readonly class ChangeLogEntity
{
	/**
	 * @param ?ChangeLogEntityType $type null for a table the log does not know
	 * @param bool $isOpenable false when the record has no page, or its page would end with an error (a deleted one)
	 * @param string $fileName name of the changed document, '' for other records
	 */
	public function __construct(
		public ?ChangeLogEntityType $type,
		public int $id,
		public string $label,
		public bool $isOpenable = false,
		public string $fileName = '',
	) {
	}
}
