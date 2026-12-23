<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\Repository\BabysitterRepository;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\BabysitterDiseaseTableMap;
use App\Model\Table\BabysitterPositionPreferenceTableMap;
use App\Model\Table\BabysitterQualificationTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\UserTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class BabysitterRepositoryTest extends DatabaseTestCase
{
	public function testCreateEmptyBabysitterAndWorkerSetTypeActiveAndClientNumber(): void
	{
		$repository = $this->repository();

		$babysitterId = $repository->createEmptyBabysitter();
		$workerId = $repository->createEmptyWorker();

		$babysitter = $this->getDatabase()->table(OpatrovatelkaTableMap::TABLE_NAME)->get($babysitterId);
		$worker = $this->getDatabase()->table(OpatrovatelkaTableMap::TABLE_NAME)->get($workerId);

		self::assertNotNull($babysitter);
		self::assertNotNull($worker);
		self::assertSame(1, (int) $babysitter->{OpatrovatelkaTableMap::COL_TYPE});
		self::assertSame(2, (int) $worker->{OpatrovatelkaTableMap::COL_TYPE});
		self::assertSame(1, (int) $babysitter->{OpatrovatelkaTableMap::COL_ACTIVE});
		self::assertSame(1, (int) $worker->{OpatrovatelkaTableMap::COL_ACTIVE});
		self::assertSame('OP' . date('y') . '001', $babysitter->{OpatrovatelkaTableMap::COL_CLIENT_NUMBER});
		self::assertSame('OP' . date('y') . '002', $worker->{OpatrovatelkaTableMap::COL_CLIENT_NUMBER});
	}

	public function testFindUpdateRowAndListsReturnStoredValuesOfTheBabysitter(): void
	{
		$repository = $this->repository();
		$userId = TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'agent4.babysitter@example.test',
		]);
		$agencyId = TestDatabase::createAgency();
		$babysitterId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-AG4-001',
			OpatrovatelkaTableMap::COL_NAME => 'Klara',
			OpatrovatelkaTableMap::COL_SURNAME => 'Novakova',
			OpatrovatelkaTableMap::COL_BIRTHDAY => '1981-02-03',
			OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId,
			OpatrovatelkaTableMap::COL_FIRST_CONTACT_USER_ID => $userId,
			OpatrovatelkaTableMap::COL_BLACKLIST => 2,
			OpatrovatelkaTableMap::COL_NOTICE => 'Agent 4 notice',
			OpatrovatelkaTableMap::COL_DAILY_CARE => 2,
			OpatrovatelkaTableMap::COL_HOURLY_CARE => 1,
		]);
		$otherId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-AG4-002',
		]);
		foreach ([[$babysitterId, 2], [$babysitterId, 1], [$otherId, 1]] as [$ownerId, $itemId]) {
			TestDatabase::insert(BabysitterDiseaseTableMap::TABLE_NAME, [
				BabysitterDiseaseTableMap::COL_BABYSITTER_ID => $ownerId,
				BabysitterDiseaseTableMap::COL_DISEASE_ID => $itemId,
			]);
			TestDatabase::insert(BabysitterQualificationTableMap::TABLE_NAME, [
				BabysitterQualificationTableMap::COL_BABYSITTER_ID => $ownerId,
				BabysitterQualificationTableMap::COL_WORK_POSITION_ID => $itemId,
			]);
		}
		TestDatabase::insert(BabysitterPositionPreferenceTableMap::TABLE_NAME, [
			BabysitterPositionPreferenceTableMap::COL_BABYSITTER_ID => $babysitterId,
			BabysitterPositionPreferenceTableMap::COL_WORK_POSITION_ID => 1,
		]);

		$row = $repository->findUpdateRow($babysitterId);

		self::assertNotNull($row);
		self::assertSame('Klara', $row['name']);
		self::assertSame('Novakova', $row['surname']);
		self::assertSame('1981-02-03', $row['birthday']->format('Y-m-d'));
		self::assertSame($agencyId, $row['agencyId']);
		self::assertSame($userId, $row['firstContactUserId']);
		self::assertSame(2, $row['blacklist']);
		self::assertSame('Agent 4 notice', $row['notice']);
		self::assertSame(2, $row['dailyCare']);
		self::assertSame(1, $row['hourlyCare']);
		self::assertSame([2, 1], $repository->findDiseaseIds($babysitterId));
		self::assertSame([2, 1], $repository->findQualificationIds($babysitterId));
		self::assertSame([1], $repository->findPreferenceIds($babysitterId));
	}

	public function testFindBabysitterRowsAppliesTypeAndFiltersWithPagination(): void
	{
		$repository = $this->repository();
		$agencyId = TestDatabase::createAgency([
			AgencyTableMap::COL_NAME => 'Filter agency',
		]);
		$matchingId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-AG4-101',
			OpatrovatelkaTableMap::COL_NAME => 'Anna',
			OpatrovatelkaTableMap::COL_SURNAME => 'Kovacova',
			OpatrovatelkaTableMap::COL_COUNTRY => 2,
			OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS => 1,
			OpatrovatelkaTableMap::COL_WORKING_STATUS => 1,
			OpatrovatelkaTableMap::COL_POHLAVIE => 1,
			OpatrovatelkaTableMap::COL_DRIVING_LICENCE => 1,
			OpatrovatelkaTableMap::COL_SMOKER => 1,
			OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId,
			OpatrovatelkaTableMap::COL_STATUS => 1,
			OpatrovatelkaTableMap::COL_BIRTHDAY => '1985-05-06',
		]);
		TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-AG4-102',
			OpatrovatelkaTableMap::COL_SURNAME => 'Novakova',
			OpatrovatelkaTableMap::COL_COUNTRY => 2,
		]);
		TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'W-AG4-103',
			OpatrovatelkaTableMap::COL_SURNAME => 'Kralova',
			OpatrovatelkaTableMap::COL_COUNTRY => 2,
			OpatrovatelkaTableMap::COL_TYPE => 2,
		]);

		$pageCount = 0;
		$totalCount = 0;
		$rows = $repository->findBabysitterRows(1, 10, 2, 1, 1, 1, 1, 1, $agencyId, 1, 'K', $pageCount, $totalCount);

		self::assertSame(1, $pageCount);
		self::assertSame(1, $totalCount);
		self::assertCount(1, $rows);
		self::assertSame($matchingId, $rows[0]['id']);
		self::assertSame('Anna', $rows[0]['name']);
		self::assertSame('Kovacova', $rows[0]['surname']);
		self::assertSame('Filter agency', $rows[0]['agencyName']);
		self::assertSame('Aktívna', $rows[0]['statusLabel']);
		self::assertNotNull($rows[0]['birthday']);
		self::assertIsInt($rows[0]['age']);
	}

	public function testFindSelectOptionsReturnSeededAndFixtureRows(): void
	{
		$repository = $this->repository();
		$agencyId = TestDatabase::createAgency([
			AgencyTableMap::COL_NAME => 'AAA Agent 4',
		]);

		self::assertSame('AAA Agent 4', $repository->findAgencySelectOptions()[$agencyId]);
		self::assertSame('Slovensko', $repository->findCountrySelectOptions()[1]);
		self::assertSame('Žena', $repository->findGenderSelectOptions()[1]);
		self::assertSame('Aktívna', $repository->findStatusSelectOptions()[1]);
		self::assertSame('Nemčina', $repository->findLanguageSelectOptions()[1]);
	}

	public function testHhsColumnsPopulateBabysitterEntity(): void
	{
		$id = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_HHS_START_DATE => '2027-03-15',
			OpatrovatelkaTableMap::COL_HHS_NIGHT_WORK => 0,
			OpatrovatelkaTableMap::COL_HHS_ADDITIONAL_NOTES => 'Notes',
		]);
		$row = $this->getDatabase()->table(OpatrovatelkaTableMap::TABLE_NAME)->get($id);
		self::assertNotNull($row);
		$entity = (new \App\Model\Factory\OpatrovatelkaFactory())->createFromActiveRow($row);
		self::assertInstanceOf(\App\Model\Entity\OpatrovatelkaEntity::class, $entity);
		self::assertSame('2027-03-15', $entity->hhsStartDate?->format('Y-m-d'));
		$profile = $this->repository()->findUpdateRow($id);
		self::assertNotNull($profile);
		self::assertInstanceOf(\DateTimeImmutable::class, $profile['hhs_start_date']);
		self::assertSame('2027-03-15', $profile['hhs_start_date']->format('Y-m-d'));
		self::assertSame(0, $entity->hhsNightWork);
		self::assertSame('Notes', $entity->hhsAdditionalNotes);
		self::assertSame(3500.0, $entity->hhsMonthlyCosts);
		self::assertSame(340.0, $entity->hhsTravelCosts);
		self::assertSame('100%/Tag', $entity->hhsHolidaySupplement);
		self::assertSame('Andrea Seyr', $entity->hhsCreatedByName);
		self::assertSame('07134- 139 3 131', $entity->hhsContactPhone);
	}

	private function repository(): BabysitterRepository
	{
		return $this->getContainer()->getByType(BabysitterRepository::class);
	}
}
