<?php declare(strict_types=1);

namespace App\Model\Enum\Turnus;

/**
 * Order the user can choose in the turnus list; the value is the parameter `order` in the address.
 */
enum TurnusListOrder: int
{
	case DATE_FROM_ASC = 1;
	case DATE_TO_ASC = 2;
	case DATE_FROM_DESC = 3;
	case DATE_TO_DESC = 4;
}
