<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Babysitter\BabysitterListRow;
use App\Model\DTO\Company\RelatedPersonRow;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Query\Babysitter\BabysitterListFilter;
use App\Model\Query\Babysitter\BabysitterListQuery;
use App\Model\Query\PageRequest;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class BabysitterListQueryTest extends DatabaseTestCase
{
	public function testFindReturnsTheNewestActiveRowsOfTheTypeWithTheirCodelists(): void
	{
		$countryId = TestDatabase::createCountry([CountryTableMap::COL_IMAGE => 'de.svg']);
		$agencyId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Agency']);
		// Values missing in the codelists must not hide the row.
		$bareId = $this->createPerson('Anna', 'Bez údajov', [
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP-1',
			OpatrovatelkaTableMap::COL_BIRTHDAY => null,
			OpatrovatelkaTableMap::COL_IMAGE => '',
			OpatrovatelkaTableMap::COL_POHLAVIE => 0,
			OpatrovatelkaTableMap::COL_COUNTRY => 0,
			OpatrovatelkaTableMap::COL_AGENCY_ID => 0,
			OpatrovatelkaTableMap::COL_STATUS => 0,
		]);
		$fullId = $this->createPerson('Eva', 'Plná', [
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP-2',
			OpatrovatelkaTableMap::COL_BIRTHDAY => new DateTimeImmutable('today')->modify('-40 years')->format('Y-m-d'),
			OpatrovatelkaTableMap::COL_IMAGE => 'eva.jpg',
			OpatrovatelkaTableMap::COL_POHLAVIE => 1,
			OpatrovatelkaTableMap::COL_COUNTRY => $countryId,
			OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId,
			OpatrovatelkaTableMap::COL_STATUS => 1,
		]);
		$this->createPerson('Neaktívna', 'Osoba', [OpatrovatelkaTableMap::COL_ACTIVE => 0]);
		$workerId = $this->createPerson('Boris', 'Pracovník', [OpatrovatelkaTableMap::COL_TYPE => PersonType::WORKER->value]);

		$result = $this->query()->find(new BabysitterListFilter(PersonType::BABYSITTER), new PageRequest(1, 10));

		self::assertSame(2, $result->totalCount);
		self::assertEquals([
			new BabysitterListRow($fullId, 'OP-2', 'Eva', 'Plná', 40, 'eva.jpg', 'Žena', 'de.svg', 'Agency', 'Aktívna', '#198754'),
			new BabysitterListRow($bareId, 'OP-1', 'Anna', 'Bez údajov', null, '', '', '', '', '', ''),
		], $result->items);
		self::assertSame([$workerId], $this->findIds(new BabysitterListFilter(PersonType::WORKER)));
	}

	public function testFindCountsTheAgeInWholeYears(): void
	{
		$this->createPerson('Eva', 'Zajtra', [
			OpatrovatelkaTableMap::COL_BIRTHDAY => new DateTimeImmutable('today +1 day')->modify('-40 years')->format('Y-m-d'),
		]);

		$result = $this->query()->find(new BabysitterListFilter(PersonType::BABYSITTER), new PageRequest(1, 10));

		self::assertSame([39], array_column($result->items, 'age'));
	}

	public function testFindAppliesEachFilterToTheRowsAndToTheirCount(): void
	{
		$matchingId = $this->createPerson('Greta', 'Kaiser', [
			OpatrovatelkaTableMap::COL_COUNTRY => 2,
			OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS => 3,
			OpatrovatelkaTableMap::COL_WORKING_STATUS => 4,
			OpatrovatelkaTableMap::COL_POHLAVIE => 5,
			OpatrovatelkaTableMap::COL_DRIVING_LICENCE => 6,
			OpatrovatelkaTableMap::COL_SMOKER => 7,
			OpatrovatelkaTableMap::COL_AGENCY_ID => 8,
			OpatrovatelkaTableMap::COL_STATUS => 9,
		]);
		$otherId = $this->createPerson('Karin', 'Novak', [OpatrovatelkaTableMap::COL_AGENCY_ID => 0]);
		$type = PersonType::BABYSITTER;

		foreach ([
			'country' => new BabysitterListFilter($type, countryId: 2),
			'language' => new BabysitterListFilter($type, languageSkillId: 3),
			'working status' => new BabysitterListFilter($type, workingStatusId: 4),
			'gender' => new BabysitterListFilter($type, genderId: 5),
			'driving licence' => new BabysitterListFilter($type, drivingLicenceId: 6),
			'smoker' => new BabysitterListFilter($type, smokerId: 7),
			'agency' => new BabysitterListFilter($type, agencyId: 8),
			'status' => new BabysitterListFilter($type, statusId: 9),
			'first letter of the surname' => new BabysitterListFilter($type, firstLetter: 'k'),
			'all' => new BabysitterListFilter($type, 2, 3, 4, 5, 6, 7, 8, 9, 'K'),
		] as $name => $filter) {
			self::assertSame([$matchingId], $this->findIds($filter), $name);
		}
		self::assertSame([$otherId, $matchingId], $this->findIds(new BabysitterListFilter($type, firstLetter: '')));
		self::assertSame([$otherId], $this->findIds(new BabysitterListFilter($type, agencyId: 0)));
		self::assertSame([], $this->findIds(new BabysitterListFilter($type, countryId: 2, firstLetter: 'N')));
		self::assertSame([], $this->findIds(new BabysitterListFilter(PersonType::WORKER, countryId: 2)));
	}

	public function testFindReturnsOnePageAndTheLastOneForAPagePastTheEnd(): void
	{
		$ids = array_map(fn (int $number): int => $this->createPerson('Eva', 'Osoba ' . $number), range(1, 5));

		foreach ([1 => [4, 3], 2 => [2, 1], 3 => [0], 99 => [0], 0 => [4, 3]] as $page => $expected) {
			$result = $this->query()->find(new BabysitterListFilter(PersonType::BABYSITTER), new PageRequest($page, 2));

			self::assertSame(5, $result->totalCount);
			self::assertSame(array_map(static fn (int $index): int => $ids[$index], $expected), array_column($result->items, 'id'), 'page ' . $page);
		}
	}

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

		self::assertEquals([
			new RelatedPersonRow($workerId, 'Boris', 'Zeman', 1, '', 0, '', ''),
			new RelatedPersonRow($zuzanaId, 'Zuzana', 'Adamova', $countryId, 'de.svg', 1, 'Aktívna', '#198754'),
		], $this->query()->findForAgency($agencyId));
	}

	private function query(): BabysitterListQuery
	{
		return $this->getContainer()->getByType(BabysitterListQuery::class);
	}

	/**
	 * @return list<int>
	 */
	private function findIds(BabysitterListFilter $filter): array
	{
		$result = $this->query()->find($filter, new PageRequest(1, 10));
		self::assertCount($result->totalCount, $result->items);

		return array_column($result->items, 'id');
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createPerson(string $name, string $surname, array $values = []): int
	{
		return TestDatabase::createBabysitter($values + [
			OpatrovatelkaTableMap::COL_NAME => $name,
			OpatrovatelkaTableMap::COL_SURNAME => $surname,
		]);
	}
}
