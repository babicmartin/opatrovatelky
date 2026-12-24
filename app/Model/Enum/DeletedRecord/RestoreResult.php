<?php declare(strict_types=1);

namespace App\Model\Enum\DeletedRecord;

enum RestoreResult
{
	case RESTORED;

	/** No such record, or it is not deleted. */
	case NOT_FOUND;

	/** The turnus belongs to a family that is deleted too; the family has to be restored first. */
	case FAMILY_DELETED;
}
