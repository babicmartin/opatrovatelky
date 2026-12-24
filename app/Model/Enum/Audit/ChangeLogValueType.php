<?php declare(strict_types=1);

namespace App\Model\Enum\Audit;

/**
 * Kind of the changed value.
 */
enum ChangeLogValueType: string
{
	case BOOL = 'bool';
	case DATE = 'date';
	case FILE = 'file';
	case FLOAT = 'float';
	case INT = 'int';
	case JUNCTION = 'junction';
	case SELECT = 'select';
	case TEXT = 'text';

	public function label(): string
	{
		return match ($this) {
			self::BOOL => 'Áno/Nie',
			self::DATE => 'Dátum',
			self::FILE => 'Súbor',
			self::FLOAT, self::INT => 'Číslo',
			self::JUNCTION => 'Zoznam',
			self::SELECT => 'Výber',
			self::TEXT => 'Text',
		};
	}
}
