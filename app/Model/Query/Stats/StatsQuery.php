<?php declare(strict_types=1);

namespace App\Model\Query\Stats;

use App\Model\DTO\Stats\CountryCount;
use App\Model\DTO\Stats\StatusCount;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\Stats\StatsSubject;
use App\Model\Query\Family\FamilyCountQuery;
use App\Model\Query\SqlConditions;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusBabysitterTableMap;
use App\Model\Table\StatusPartnerTableMap;

/**
 * Counts for the statistics page. A number equals the number of rows in the list it links to,
 * so deleted records, projects among families and workers among babysitters do not count.
 */
final readonly class StatsQuery
{
	public function __construct(
		private LookupCountQuery $lookupCountQuery,
		private FamilyCountQuery $familyCountQuery,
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
				$this->createBabysitterConditions(),
			),
			StatsSubject::FAMILY => $this->familyCountQuery->countByStatus(FamilyType::FAMILY),
			StatsSubject::PARTNER => $this->lookupCountQuery->countByStatus(
				StatusPartnerTableMap::TABLE_NAME,
				PartnerTableMap::TABLE_NAME,
				PartnerTableMap::COL_STATUS,
				$this->createPartnerConditions(),
			),
			StatsSubject::AGENCY => $this->lookupCountQuery->countByStatus(
				StatusPartnerTableMap::TABLE_NAME,
				AgencyTableMap::TABLE_NAME,
				AgencyTableMap::COL_STATUS,
				$this->createAgencyConditions(),
			),
		};
	}

	/**
	 * @return list<CountryCount>
	 */
	public function countByCountry(StatsSubject $subject): array
	{
		return match ($subject) {
			StatsSubject::BABYSITTER => $this->lookupCountQuery->countByCountry(
				OpatrovatelkaTableMap::TABLE_NAME,
				OpatrovatelkaTableMap::COL_COUNTRY,
				$this->createBabysitterConditions(),
			),
			StatsSubject::FAMILY => $this->familyCountQuery->countByCountry(FamilyType::FAMILY),
			StatsSubject::PARTNER => $this->lookupCountQuery->countByCountry(
				PartnerTableMap::TABLE_NAME,
				PartnerTableMap::COL_STATE,
				$this->createPartnerConditions(),
			),
			StatsSubject::AGENCY => $this->lookupCountQuery->countByCountry(
				AgencyTableMap::TABLE_NAME,
				AgencyTableMap::COL_STATE,
				$this->createAgencyConditions(),
			),
		};
	}

	private function createBabysitterConditions(): SqlConditions
	{
		return (new SqlConditions())
			->add('t.' . OpatrovatelkaTableMap::COL_TYPE . ' = ?', PersonType::BABYSITTER->value)
			->add('t.' . OpatrovatelkaTableMap::COL_ACTIVE . ' = 1');
	}

	private function createPartnerConditions(): SqlConditions
	{
		return (new SqlConditions())->add('t.' . PartnerTableMap::COL_ACTIVE . ' = 1');
	}

	private function createAgencyConditions(): SqlConditions
	{
		return (new SqlConditions())->add('t.' . AgencyTableMap::COL_ACTIVE . ' = 1');
	}
}
