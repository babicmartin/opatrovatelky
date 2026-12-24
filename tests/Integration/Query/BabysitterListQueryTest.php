<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Company\RelatedPersonRow;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Query\Babysitter\BabysitterListQuery;
use App\Model\Table\CountryTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class BabysitterListQueryTest extends DatabaseTestCase
{
	public function testFindForAgencyReturnsItsBabysittersAndWorkersByName(): void
	{
		$countryId = TestDatabase::createCountry([CountryTableMap::COL_IMAGE => 'de.svg']);
		$agencyId = TestDatabase::createAgency();
		$zuzanaId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_NAME => 'Zuzana',
			OpatrovatelkaTableMap::COL_SURNAME => 'Adamova',
			OpatrovatelkaTableMap::COL_COUNTRY => $countryId,
			OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId,
		]);
		// A status missing in the codelist must not hide the person.
		$workerId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_NAME => 'Boris',
			OpatrovatelkaTableMap::COL_SURNAME => 'Zeman',
			OpatrovatelkaTableMap::COL_TYPE => PersonType::WORKER->value,
			OpatrovatelkaTableMap::COL_STATUS => 0,
			OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId,
		]);
		TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_AGENCY_ID => TestDatabase::createAgency()]);

		$query = $this->getContainer()->getByType(BabysitterListQuery::class);

		self::assertEquals([
			new RelatedPersonRow($workerId, 'Boris', 'Zeman', 1, '', 0, '', ''),
			new RelatedPersonRow($zuzanaId, 'Zuzana', 'Adamova', $countryId, 'de.svg', 1, 'Aktívna', '#198754'),
		], $query->findForAgency($agencyId));
	}
}
