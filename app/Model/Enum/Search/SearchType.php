<?php declare(strict_types=1);

namespace App\Model\Enum\Search;

/**
 * What is searched for. The numbers are sent by the browser (www/js, SearchControl.latte).
 */
enum SearchType: int
{
	case BABYSITTER = 1;
	case FAMILY = 2;
	case PARTNER = 3;
	case AGENCY = 4;
	case FAMILY_CONTACT = 5;
}
