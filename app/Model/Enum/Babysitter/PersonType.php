<?php declare(strict_types=1);

namespace App\Model\Enum\Babysitter;

/**
 * Column `type` of `sn_opatrovatelky`: a babysitter and a worker share one table.
 */
enum PersonType: int
{
	case BABYSITTER = 1;
	case WORKER = 2;
}
