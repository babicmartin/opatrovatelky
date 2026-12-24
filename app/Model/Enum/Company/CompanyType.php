<?php declare(strict_types=1);

namespace App\Model\Enum\Company;

use App\Model\Table\AgencyTableMap;
use App\Model\Table\PartnerTableMap;

/**
 * A partner and an agency are two tables with the same columns.
 */
enum CompanyType
{
	case PARTNER;
	case AGENCY;

	/**
	 * @return literal-string
	 */
	public function tableName(): string
	{
		return match ($this) {
			self::PARTNER => PartnerTableMap::TABLE_NAME,
			self::AGENCY => AgencyTableMap::TABLE_NAME,
		};
	}
}
