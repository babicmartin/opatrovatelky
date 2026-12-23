<?php declare(strict_types=1);

namespace App\Model\Query\Stats;

use App\Model\DTO\Stats\CountryCount;
use App\Model\DTO\Stats\StatusCount;
use App\Model\Enum\Stats\StatsSubject;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusBabysitterTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\StatusPartnerTableMap;

/**
 * Counts for the statistics page. Every row of the table counts: deleted ones too,
 * projects among families and workers among babysitters.
 */
final readonly class StatsQuery
{
	public function __construct(
		private LookupCountQuery $lookupCountQuery,
	) {
	}

	/**
	 * @return list<StatusCount>
	 */
	public function countByStatus(StatsSubject $subject): array
	{
		return match ($subject) {
			StatsSubject::BABYSITTER => $this->lookupCountQuery->countByStatus(
				StatusBabysitterTableMap::TABLE_NAME,
				OpatrovatelkaTableMap::TABLE_NAME,
				OpatrovatelkaTableMap::COL_STATUS,
			),
			StatsSubject::FAMILY => $this->lookupCountQuery->countByStatus(
				StatusFamilyTableMap::TABLE_NAME,
				FamilyTableMap::TABLE_NAME,
				FamilyTableMap::COL_STATUS,
			),
			StatsSubject::PARTNER => $this->lookupCountQuery->countByStatus(
				StatusPartnerTableMap::TABLE_NAME,
				PartnerTableMap::TABLE_NAME,
				PartnerTableMap::COL_STATUS,
			),
			StatsSubject::AGENCY => $this->lookupCountQuery->countByStatus(
				StatusPartnerTableMap::TABLE_NAME,
				AgencyTableMap::TABLE_NAME,
				AgencyTableMap::COL_STATUS,
			),
		};
	}

	/**
	 * @return list<CountryCount>
	 */
	public function countByCountry(StatsSubject $subject): array
	{
		return match ($subject) {
			StatsSubject::BABYSITTER => $this->lookupCountQuery->countByCountry(OpatrovatelkaTableMap::TABLE_NAME, OpatrovatelkaTableMap::COL_COUNTRY),
			StatsSubject::FAMILY => $this->lookupCountQuery->countByCountry(FamilyTableMap::TABLE_NAME, FamilyTableMap::COL_STATE),
			StatsSubject::PARTNER => $this->lookupCountQuery->countByCountry(PartnerTableMap::TABLE_NAME, PartnerTableMap::COL_STATE),
			StatsSubject::AGENCY => $this->lookupCountQuery->countByCountry(AgencyTableMap::TABLE_NAME, AgencyTableMap::COL_STATE),
		};
	}
}
