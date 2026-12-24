<?php declare(strict_types=1);

namespace App\Model\Enum\Audit;

use App\Model\Enum\LabelOptionsTrait;

/**
 * What happened to the value. The value of the case is the `status` parameter of the change log address.
 */
enum ChangeLogAction: string
{
	use LabelOptionsTrait;

	case CREATED = 'created';
	case UPDATED = 'updated';
	case DELETED = 'deleted';

	public function label(): string
	{
		return match ($this) {
			self::CREATED => 'Vytvorené',
			self::UPDATED => 'Upravené',
			self::DELETED => 'Vymazané',
		};
	}

	/**
	 * Autosave of one field records no action, there it follows from the values.
	 *
	 * @param ?string $recorded action from the metadata of the change
	 */
	public static function resolve(?string $recorded, bool $hasOldValue, bool $hasNewValue): self
	{
		return match ($recorded) {
			'uploaded', 'created', 'added' => self::CREATED,
			'deleted', 'removed' => self::DELETED,
			'updated' => self::UPDATED,
			default => match (true) {
				!$hasOldValue && $hasNewValue => self::CREATED,
				$hasOldValue && !$hasNewValue => self::DELETED,
				default => self::UPDATED,
			},
		};
	}
}
