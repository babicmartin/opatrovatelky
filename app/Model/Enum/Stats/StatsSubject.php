<?php declare(strict_types=1);

namespace App\Model\Enum\Stats;

/**
 * What the statistics page counts.
 */
enum StatsSubject
{
	case BABYSITTER;
	case FAMILY;
	case PARTNER;
	case AGENCY;
}
