<?php declare(strict_types=1);

namespace App\Model\Query\Audit;

use App\Model\Enum\Audit\ChangeLogAction;
use App\Model\Enum\Audit\ChangeLogSection;
use DateTimeImmutable;

/**
 * Filter of the change log; null means the filter is not set.
 */
final readonly class ChangeLogFilter
{
	/**
	 * @param ?string $entity part of the name or of the ID of the changed record
	 * @param ?string $text part of the field, of its values or of the author
	 */
	public function __construct(
		public ?int $userId = null,
		public ?DateTimeImmutable $dateFrom = null,
		public ?DateTimeImmutable $dateTo = null,
		public ?ChangeLogSection $section = null,
		public ?ChangeLogAction $action = null,
		public ?string $entity = null,
		public ?string $text = null,
	) {
	}
}
