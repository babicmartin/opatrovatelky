<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\Query\Turnus\TurnusFilterOptionQuery;
use App\Model\Query\Turnus\TurnusListFilter;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\TurnusTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class TurnusFilterOptionQueryTest extends DatabaseTestCase
{
	/**
	 * A filter offers only what the list below it has, and its own choice does not narrow it.
	 */
	public function testOptionsFollowTheListButNotTheirOwnChoice(): void
	{
		$austrianId = TestDatabase::createFamily([FamilyTableMap::COL_STATE => 2]);
		$slovakId = TestDatabase::createFamily([FamilyTableMap::COL_STATE => 1]);
		$alfaId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Alfa']);
		$betaId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Beta']);
		$deletedOnlyId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Iba zmazany turnus']);
		$create = static fn (int $familyId, int $agencyId, int $deleted = 0): int => TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_AGENCY_ID => $agencyId,
			TurnusTableMap::COL_STATUS => 1,
			TurnusTableMap::COL_DELETED => $deleted,
		]);
		$create($austrianId, $betaId);
		$create($austrianId, $betaId);
		$create($slovakId, $alfaId);
		$create($slovakId, $deletedOnlyId, 1);

		$query = $this->getContainer()->getByType(TurnusFilterOptionQuery::class);
		$filter = static fn (?int $countryId, ?int $agencyId, ?int $statusId = null): TurnusListFilter => new TurnusListFilter(
			isFinished: false,
			isSortedByDate: false,
			statusId: $statusId,
			countryId: $countryId,
			agencyId: $agencyId,
		);

		$all = $filter(null, null);
		self::assertSame([2 => 'Rakúsko', 1 => 'Slovensko'], $query->findCountries($all));
		self::assertSame([$alfaId => 'Alfa', $betaId => 'Beta'], $query->findAgencies($all));

		$austria = $filter(2, null);
		self::assertSame([2 => 'Rakúsko', 1 => 'Slovensko'], $query->findCountries($austria));
		self::assertSame([$betaId => 'Beta'], $query->findAgencies($austria));

		$alfa = $filter(null, $alfaId);
		self::assertSame([1 => 'Slovensko'], $query->findCountries($alfa));
		self::assertSame([$alfaId => 'Alfa', $betaId => 'Beta'], $query->findAgencies($alfa));

		self::assertSame([], $query->findCountries($filter(null, null, 2)));
	}
}
