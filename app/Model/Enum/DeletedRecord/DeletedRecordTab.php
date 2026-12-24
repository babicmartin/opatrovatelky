<?php declare(strict_types=1);

namespace App\Model\Enum\DeletedRecord;

/**
 * Tabs of the page with deleted records. The value is the `tab` parameter of its address.
 */
enum DeletedRecordTab: string
{
	case FAMILIES = 'families';
	case TURNUSES = 'turnus';

	public function label(): string
	{
		return match ($this) {
			self::FAMILIES => 'Rodiny a projekty',
			self::TURNUSES => 'Turnusy',
		};
	}
}
