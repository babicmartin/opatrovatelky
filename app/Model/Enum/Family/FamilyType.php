<?php declare(strict_types=1);

namespace App\Model\Enum\Family;

/**
 * Column `type` of `sn_families`: a family and a project share one table.
 */
enum FamilyType: int
{
	case FAMILY = 1;
	case PROJECT = 2;
}
