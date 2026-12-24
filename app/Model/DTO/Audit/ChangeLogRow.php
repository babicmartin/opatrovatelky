<?php declare(strict_types=1);

namespace App\Model\DTO\Audit;

use App\Model\Enum\Audit\ChangeLogAction;
use DateTimeImmutable;

/**
 * Row of the change log.
 */
final readonly class ChangeLogRow
{
	/**
	 * @param string $userName '' when nobody was signed in or the account no longer exists
	 */
	public function __construct(
		public int $id,
		public ?DateTimeImmutable $createdAt,
		public string $userName,
		public string $sectionLabel,
		public string $contextLabel,
		public ChangeLogEntity $entity,
		public string $fieldLabel,
		public string $valueTypeLabel,
		public ?string $oldValueId,
		public ?string $oldValueLabel,
		public ?string $newValueId,
		public ?string $newValueLabel,
		public ChangeLogAction $action,
	) {
	}
}
