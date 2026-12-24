<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Babysitter\BabysitterDetail;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Repository\BabysitterRepository;
use App\Model\Table\BabysitterDiseaseTableMap;
use App\Model\Table\BabysitterPositionPreferenceTableMap;
use App\Model\Table\BabysitterQualificationTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\ClientNumberRaceTrait;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class BabysitterRepositoryTest extends DatabaseTestCase
{
	use ClientNumberRaceTrait;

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

	/** Numbers of inactive people and of other years count as they are, only a gap is filled. */
	public function testClientNumberIsTheFirstFreeOneOfTheYear(): void
	{
		$year = date('y');
		foreach (['001' => 1, '002' => 0, '004' => 1] as $number => $active) {
			TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP' . $year . $number, OpatrovatelkaTableMap::COL_ACTIVE => $active]);
		}
		TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP00003']);
		$repository = $this->repository();
		$ids = [$repository->createEmptyBabysitter(), $repository->createEmptyWorker()];

		self::assertSame(['OP' . $year . '003', 'OP' . $year . '005'], array_map($this->findClientNumber(...), $ids));

		$repository->generateClientNumberIfMissing($ids[0]);
		self::assertSame('OP' . $year . '003', $this->findClientNumber($ids[0]));
	}

	/** Somebody else saves the number after the used ones were read. */
	public function testNumberTakenInTheMeantimeIsReplacedByTheNextFreeOne(): void
	{
		$prefix = 'OP' . date('y');
		$id = 0;

		$this->runWithNumberTaken(
			static fn (): int => TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_CLIENT_NUMBER => $prefix . '001']),
			function () use (&$id): void {
				$id = $this->repository()->createEmptyBabysitter();
			},
		);

		self::assertSame($prefix . '002', $this->findClientNumber($id));
	}

	/** Every value is different, so a swapped column cannot pass. */
	public function testFindReturnsTheWholeDetail(): void
	{
		$id = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_TYPE => 2,
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP-7',
			OpatrovatelkaTableMap::COL_NAME => 'Klara',
			OpatrovatelkaTableMap::COL_SURNAME => 'Novakova',
			OpatrovatelkaTableMap::COL_POHLAVIE => 3,
			OpatrovatelkaTableMap::COL_COUNTRY => 4,
			OpatrovatelkaTableMap::COL_STATUS => 5,
			OpatrovatelkaTableMap::COL_BIRTHDAY => '1981-02-03',
			OpatrovatelkaTableMap::COL_IMAGE => 'klara.jpg',
			OpatrovatelkaTableMap::COL_SMOKER => 6,
			OpatrovatelkaTableMap::COL_HEIGHT => '170',
			OpatrovatelkaTableMap::COL_WEIGHT => '65',
			OpatrovatelkaTableMap::COL_PHONE => '0900 1',
			OpatrovatelkaTableMap::COL_PHONE2 => '0900 2',
			OpatrovatelkaTableMap::COL_EMAIL => 'klara@example.test',
			OpatrovatelkaTableMap::COL_DRIVING_LICENCE => 7,
			OpatrovatelkaTableMap::COL_CITY => 'Mesto',
			OpatrovatelkaTableMap::COL_STREET => 'Ulica',
			OpatrovatelkaTableMap::COL_POSTAL_CODE => '01001',
			OpatrovatelkaTableMap::COL_WORKING_STATUS => 8,
			OpatrovatelkaTableMap::COL_AGENCY_ID => 9,
			OpatrovatelkaTableMap::COL_CONTACT_PERSON_NAME => 'Kontakt',
			OpatrovatelkaTableMap::COL_CONTACT_PERSON_PHONE => '0900 3',
			OpatrovatelkaTableMap::COL_REQUIREMENTS => 'Poziadavky',
			OpatrovatelkaTableMap::COL_NOTICE => 'Poznamka',
			OpatrovatelkaTableMap::COL_BLACKLIST => 10,
			OpatrovatelkaTableMap::COL_FIRST_CONTACT_USER_ID => 11,
			OpatrovatelkaTableMap::COL_ABOUT => 'O sebe',
			OpatrovatelkaTableMap::COL_ALLERGY => 12,
			OpatrovatelkaTableMap::COL_ALLERGY_DETAIL => 'Pel',
			OpatrovatelkaTableMap::COL_EDUCATION => 13,
			OpatrovatelkaTableMap::COL_COURSE => 14,
			OpatrovatelkaTableMap::COL_COURSE_DETAIL => 'Kurz',
			OpatrovatelkaTableMap::COL_READY_DRIVE => 15,
			OpatrovatelkaTableMap::COL_HOW_LONG_WORK => '5 rokov',
			OpatrovatelkaTableMap::COL_HOW_LONG_WORK_GERMAN => '2 roky',
			OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS => 16,
			OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS_OTHER => 'Anglictina',
			OpatrovatelkaTableMap::COL_DAILY_CARE => 17,
			OpatrovatelkaTableMap::COL_HOURLY_CARE => 18,
			OpatrovatelkaTableMap::COL_TIME_SCALE => '6 tyzdnov',
			OpatrovatelkaTableMap::COL_WORK_PLACE => 'Domacnost',
			OpatrovatelkaTableMap::COL_WORK_DESCRIPTION => 'Popis',
			OpatrovatelkaTableMap::COL_GENERAL_ACTIVITIES => 'Varenie',
			OpatrovatelkaTableMap::COL_RATING_AGENCY => 'Hodnotenie',
			OpatrovatelkaTableMap::COL_PROFIL_SHOW_CONTACT => 19,
			OpatrovatelkaTableMap::COL_JOB_POSITION_INTEREST => 'Zvarac',
			OpatrovatelkaTableMap::COL_WORK_SHOES => 20,
			OpatrovatelkaTableMap::COL_SHOE_SIZE => '42',
			OpatrovatelkaTableMap::COL_GERMAN_TAX_ID => 'TAX-1',
			OpatrovatelkaTableMap::COL_ACCOMMODATION_TYPE => 21,
			OpatrovatelkaTableMap::COL_HHS_START_DATE => '2027-03-15',
			OpatrovatelkaTableMap::COL_HHS_NIGHT_WORK => 1,
			OpatrovatelkaTableMap::COL_HHS_ADDITIONAL_NOTES => 'HHS poznamka',
			OpatrovatelkaTableMap::COL_HHS_MONTHLY_COSTS => 3500.5,
			OpatrovatelkaTableMap::COL_HHS_TRAVEL_COSTS => 340.25,
			OpatrovatelkaTableMap::COL_HHS_HOLIDAY_SUPPLEMENT => '75%/Tag',
			OpatrovatelkaTableMap::COL_HHS_CREATED_BY_NAME => 'Jana',
			OpatrovatelkaTableMap::COL_HHS_CONTACT_PHONE => '+43 1',
		]);

		self::assertEquals(new BabysitterDetail(
			id: $id,
			type: PersonType::WORKER,
			clientNumber: 'OP-7',
			name: 'Klara',
			surname: 'Novakova',
			genderId: 3,
			countryId: 4,
			statusId: 5,
			birthday: new DateTimeImmutable('1981-02-03'),
			image: 'klara.jpg',
			smokerId: 6,
			height: '170',
			weight: '65',
			phone: '0900 1',
			phone2: '0900 2',
			email: 'klara@example.test',
			drivingLicenceId: 7,
			city: 'Mesto',
			street: 'Ulica',
			postalCode: '01001',
			workingStatusId: 8,
			agencyId: 9,
			contactPersonName: 'Kontakt',
			contactPersonPhone: '0900 3',
			requirements: 'Poziadavky',
			notice: 'Poznamka',
			blacklist: 10,
			firstContactUserId: 11,
			about: 'O sebe',
			allergy: 12,
			allergyDetail: 'Pel',
			educationId: 13,
			course: 14,
			courseDetail: 'Kurz',
			readyDrive: 15,
			howLongWork: '5 rokov',
			howLongWorkGerman: '2 roky',
			languageSkillId: 16,
			languageSkillsOther: 'Anglictina',
			dailyCare: 17,
			hourlyCare: 18,
			timeScale: '6 tyzdnov',
			workPlace: 'Domacnost',
			workDescription: 'Popis',
			generalActivities: 'Varenie',
			ratingAgency: 'Hodnotenie',
			profilShowContact: 19,
			jobPositionInterest: 'Zvarac',
			workShoes: 20,
			shoeSize: '42',
			germanTaxId: 'TAX-1',
			accommodationTypeId: 21,
			hhsStartDate: new DateTimeImmutable('2027-03-15'),
			hhsNightWork: 1,
			hhsAdditionalNotes: 'HHS poznamka',
			hhsMonthlyCosts: 3500.5,
			hhsTravelCosts: 340.25,
			hhsHolidaySupplement: '75%/Tag',
			hhsCreatedByName: 'Jana',
			hhsContactPhone: '+43 1',
		), $this->repository()->find($id));
	}

	/** An unfilled HHS answer is not "no" and an unfilled amount is not zero. */
	public function testFindTellsUnfilledHhsValuesFromZero(): void
	{
		$columns = [
			OpatrovatelkaTableMap::COL_HHS_NIGHT_WORK,
			OpatrovatelkaTableMap::COL_HHS_MONTHLY_COSTS,
			OpatrovatelkaTableMap::COL_HHS_TRAVEL_COSTS,
			OpatrovatelkaTableMap::COL_HHS_ADDITIONAL_NOTES,
			OpatrovatelkaTableMap::COL_HHS_HOLIDAY_SUPPLEMENT,
			OpatrovatelkaTableMap::COL_HHS_CREATED_BY_NAME,
			OpatrovatelkaTableMap::COL_HHS_CONTACT_PHONE,
		];
		$read = function (array $values) use ($columns): array {
			$detail = $this->repository()->find(TestDatabase::createBabysitter(array_combine($columns, $values)));
			self::assertNotNull($detail);

			return [
				$detail->hhsNightWork,
				$detail->hhsMonthlyCosts,
				$detail->hhsTravelCosts,
				$detail->hhsAdditionalNotes,
				$detail->hhsHolidaySupplement,
				$detail->hhsCreatedByName,
				$detail->hhsContactPhone,
			];
		};

		self::assertSame([null, null, null, null, null, null, null], $read([null, null, null, null, null, null, null]));
		self::assertSame([0, 0.0, 0.0, '', '', '', ''], $read([0, 0, 0, '', '', '', '']));
	}

	#[TestWith([1, true, false])]
	#[TestWith([2, false, true])]
	#[TestWith([0, false, false])]
	#[TestWith([9, false, false])]
	public function testFindOpensAlsoACardWithoutAValidType(int $type, bool $isBabysitter, bool $isWorker): void
	{
		$detail = $this->repository()->find(TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_TYPE => $type]));

		self::assertNotNull($detail);
		self::assertSame([$isBabysitter, $isWorker], [$detail->isBabysitter(), $detail->isWorker()]);
	}

	public function testFindDoesNotReturnAnInactiveOrUnknownPerson(): void
	{
		self::assertNull($this->repository()->find(TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_ACTIVE => 0])));
		self::assertNull($this->repository()->find(999_999));
	}

	public function testRelatedIdsBelongToThePersonOnly(): void
	{
		$repository = $this->repository();
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-AG4-001']);
		$otherId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-AG4-002']);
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

		self::assertSame([2, 1], $repository->findDiseaseIds($babysitterId));
		self::assertSame([2, 1], $repository->findQualificationIds($babysitterId));
		self::assertSame([1], $repository->findPreferenceIds($babysitterId));
	}

	/**
	 * Three selects, three rules: a turnus offers everybody, a task the active ones,
	 * a proposal only active babysitters with a gender and a country.
	 */
	public function testOptionsOfATurnusATaskAndAProposal(): void
	{
		$repository = $this->repository();
		$complete = [OpatrovatelkaTableMap::COL_POHLAVIE => 1, OpatrovatelkaTableMap::COL_COUNTRY => 1];
		$babysitterId = TestDatabase::createBabysitter($complete + [
			OpatrovatelkaTableMap::COL_NAME => 'Anna',
			OpatrovatelkaTableMap::COL_SURNAME => 'Adamova',
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-1',
		]);
		$incompleteId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_NAME => 'Beata',
			OpatrovatelkaTableMap::COL_SURNAME => 'Bez krajiny',
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-2',
			OpatrovatelkaTableMap::COL_POHLAVIE => 1,
			OpatrovatelkaTableMap::COL_COUNTRY => 0,
		]);
		$workerId = TestDatabase::createBabysitter($complete + [
			OpatrovatelkaTableMap::COL_NAME => 'Cyril',
			OpatrovatelkaTableMap::COL_SURNAME => 'Pracovnik',
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'W-3',
			OpatrovatelkaTableMap::COL_TYPE => 2,
		]);
		$inactiveId = TestDatabase::createBabysitter($complete + [
			OpatrovatelkaTableMap::COL_NAME => 'Dana',
			OpatrovatelkaTableMap::COL_SURNAME => 'Aaneaktivna',
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-4',
			OpatrovatelkaTableMap::COL_ACTIVE => 0,
		]);

		self::assertSame([
			0 => '---',
			$inactiveId => 'Aaneaktivna Dana, B-4',
			$babysitterId => 'Adamova Anna, B-1',
			$incompleteId => 'Bez krajiny Beata, B-2',
			$workerId => 'Pracovnik Cyril, W-3',
		], $repository->findOptionsForTurnus());

		$active = [
			0 => '---',
			$babysitterId => 'Adamova Anna B-1',
			$incompleteId => 'Bez krajiny Beata B-2',
			$workerId => 'Pracovnik Cyril W-3',
		];
		self::assertSame($active, $repository->findOptionsForTodo());
		self::assertSame($active + [$inactiveId => 'Aaneaktivna Dana B-4'], $repository->findOptionsForTodo($inactiveId));

		$proposed = [0 => '---', $babysitterId => 'Adamova Anna B-1'];
		self::assertSame($proposed, $repository->findOptionsForProposal());
		self::assertSame($proposed + [$inactiveId => 'Aaneaktivna Dana B-4'], $repository->findOptionsForProposal($inactiveId));
		self::assertSame($proposed, $repository->findOptionsForProposal(999_999));
	}

	/** The amounts and the contact come from the default values of the columns. */
	public function testFindReadsTheDefaultHhsValuesOfANewCard(): void
	{
		$id = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_HHS_START_DATE => '2027-03-15',
			OpatrovatelkaTableMap::COL_HHS_NIGHT_WORK => 0,
			OpatrovatelkaTableMap::COL_HHS_ADDITIONAL_NOTES => 'Notes',
		]);
		$detail = $this->repository()->find($id);

		self::assertNotNull($detail);
		self::assertSame('2027-03-15', $detail->hhsStartDate?->format('Y-m-d'));
		self::assertSame(0, $detail->hhsNightWork);
		self::assertSame('Notes', $detail->hhsAdditionalNotes);
		self::assertSame(3500.0, $detail->hhsMonthlyCosts);
		self::assertSame(340.0, $detail->hhsTravelCosts);
		self::assertSame('100%/Tag', $detail->hhsHolidaySupplement);
		self::assertSame('Andrea Seyr', $detail->hhsCreatedByName);
		self::assertSame('07134- 139 3 131', $detail->hhsContactPhone);
	}

	private function findClientNumber(int $id): string
	{
		return (string) $this->getDatabase()->table(OpatrovatelkaTableMap::TABLE_NAME)->get($id)?->{OpatrovatelkaTableMap::COL_CLIENT_NUMBER};
	}

	private function repository(): BabysitterRepository
	{
		return $this->getContainer()->getByType(BabysitterRepository::class);
	}
}
