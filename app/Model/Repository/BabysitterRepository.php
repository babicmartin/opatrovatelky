<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Enum\Babysitter\PersonType;
use App\Model\Service\Turnus\TurnusInvoicePaymentStatusService;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\BabysitterDiseaseTableMap;
use App\Model\Table\BabysitterPositionPreferenceTableMap;
use App\Model\Table\BabysitterQualificationTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PohlavieTableMap;
use App\Model\Table\SelectWorkPositionTableMap;
use App\Model\Table\StatusBabysitterTableMap;
use App\Model\Table\StatusFaTableMap;
use App\Model\Table\StatusTurnusTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;

class BabysitterRepository extends BaseRepository
{
	public function __construct(
		Explorer $database,
		DateService $dateService,
		private readonly TurnusInvoicePaymentStatusService $invoicePaymentStatusService,
	) {
		parent::__construct($database, $dateService);
	}

	protected function getTableName(): string
	{
		return OpatrovatelkaTableMap::TABLE_NAME;
	}

	public function createEmptyBabysitter(): int
	{
		$row = $this->insert([
			OpatrovatelkaTableMap::COL_TYPE => PersonType::BABYSITTER->value,
			OpatrovatelkaTableMap::COL_ACTIVE => 1,
		]);

		if (!$row instanceof \Nette\Database\Table\ActiveRow) {
			throw new \RuntimeException('Babysitter row was not created.');
		}

		$id = (int) $row->{OpatrovatelkaTableMap::COL_ID};
		$this->generateClientNumberIfMissing($id);

		return $id;
	}

	public function createEmptyWorker(): int
	{
		$row = $this->insert([
			OpatrovatelkaTableMap::COL_TYPE => PersonType::WORKER->value,
			OpatrovatelkaTableMap::COL_ACTIVE => 1,
		]);

		if (!$row instanceof \Nette\Database\Table\ActiveRow) {
			throw new \RuntimeException('Worker row was not created.');
		}

		$id = (int) $row->{OpatrovatelkaTableMap::COL_ID};
		$this->generateClientNumberIfMissing($id);

		return $id;
	}

	public function generateClientNumberIfMissing(int $id): void
	{
		$row = $this->getItem($id);
		if ($row === null || (string) ($row->{OpatrovatelkaTableMap::COL_CLIENT_NUMBER} ?? '') !== '') {
			return;
		}

		$prefix = 'OP' . date('y');
		$index = 1;
		do {
			$clientNumber = $prefix . str_pad((string) $index, 3, '0', STR_PAD_LEFT);
			$exists = $this->findAll()
				->where(OpatrovatelkaTableMap::COL_CLIENT_NUMBER, $clientNumber)
				->fetch() !== null;
			$index++;
		} while ($exists);

		$this->update($id, [
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => $clientNumber,
		]);
	}

	public function countActiveWorkers(): int
	{
		return $this->database->table(OpatrovatelkaTableMap::TABLE_NAME)
			->where(OpatrovatelkaTableMap::COL_ACTIVE, 1)
			->where(OpatrovatelkaTableMap::COL_TYPE, PersonType::WORKER->value)
			->where(OpatrovatelkaTableMap::COL_STATUS, 1)
			->count('*');
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function findUpdateRow(int $id): ?array
	{
		$row = $this->findAll()
			->where(OpatrovatelkaTableMap::COL_ID, $id)
			->where(OpatrovatelkaTableMap::COL_ACTIVE, 1)
			->fetch();

		if ($row === null) {
			return null;
		}

		return [
			'id' => (int) $row->{OpatrovatelkaTableMap::COL_ID},
			'hhs_start_date' => $this->dateService->tryCreateFromDb((string) ($row->{OpatrovatelkaTableMap::COL_HHS_START_DATE} ?? '')),
			'hhs_night_work' => $row->{OpatrovatelkaTableMap::COL_HHS_NIGHT_WORK},
			'hhs_additional_notes' => $row->{OpatrovatelkaTableMap::COL_HHS_ADDITIONAL_NOTES},
			'hhs_monthly_costs' => $row->{OpatrovatelkaTableMap::COL_HHS_MONTHLY_COSTS},
			'hhs_travel_costs' => $row->{OpatrovatelkaTableMap::COL_HHS_TRAVEL_COSTS},
			'hhs_holiday_supplement' => $row->{OpatrovatelkaTableMap::COL_HHS_HOLIDAY_SUPPLEMENT},
			'hhs_created_by_name' => $row->{OpatrovatelkaTableMap::COL_HHS_CREATED_BY_NAME},
			'hhs_contact_phone' => $row->{OpatrovatelkaTableMap::COL_HHS_CONTACT_PHONE},
			'clientNumber' => (string) ($row->{OpatrovatelkaTableMap::COL_CLIENT_NUMBER} ?? ''),
			'name' => (string) ($row->{OpatrovatelkaTableMap::COL_NAME} ?? ''),
			'surname' => (string) ($row->{OpatrovatelkaTableMap::COL_SURNAME} ?? ''),
			'pohlavie' => (int) ($row->{OpatrovatelkaTableMap::COL_POHLAVIE} ?? 0),
			'country' => (int) ($row->{OpatrovatelkaTableMap::COL_COUNTRY} ?? 0),
			'status' => (int) ($row->{OpatrovatelkaTableMap::COL_STATUS} ?? 0),
			'birthday' => $this->dateService->tryCreateFromDb((string) ($row->{OpatrovatelkaTableMap::COL_BIRTHDAY} ?? '')),
			'image' => (string) ($row->{OpatrovatelkaTableMap::COL_IMAGE} ?? ''),
			'smoker' => (int) ($row->{OpatrovatelkaTableMap::COL_SMOKER} ?? 0),
			'height' => (string) ($row->{OpatrovatelkaTableMap::COL_HEIGHT} ?? ''),
			'weight' => (string) ($row->{OpatrovatelkaTableMap::COL_WEIGHT} ?? ''),
			'phone' => (string) ($row->{OpatrovatelkaTableMap::COL_PHONE} ?? ''),
			'phone2' => (string) ($row->{OpatrovatelkaTableMap::COL_PHONE2} ?? ''),
			'email' => (string) ($row->{OpatrovatelkaTableMap::COL_EMAIL} ?? ''),
			'drivingLicence' => (int) ($row->{OpatrovatelkaTableMap::COL_DRIVING_LICENCE} ?? 0),
			'city' => (string) ($row->{OpatrovatelkaTableMap::COL_CITY} ?? ''),
			'street' => (string) ($row->{OpatrovatelkaTableMap::COL_STREET} ?? ''),
			'postalCode' => (string) ($row->{OpatrovatelkaTableMap::COL_POSTAL_CODE} ?? ''),
			'workingStatus' => (int) ($row->{OpatrovatelkaTableMap::COL_WORKING_STATUS} ?? 0),
			'agencyId' => (int) ($row->{OpatrovatelkaTableMap::COL_AGENCY_ID} ?? 0),
			'contactPersonName' => (string) ($row->{OpatrovatelkaTableMap::COL_CONTACT_PERSON_NAME} ?? ''),
			'contactPersonPhone' => (string) ($row->{OpatrovatelkaTableMap::COL_CONTACT_PERSON_PHONE} ?? ''),
			'requirements' => (string) ($row->{OpatrovatelkaTableMap::COL_REQUIREMENTS} ?? ''),
			'notice' => (string) ($row->{OpatrovatelkaTableMap::COL_NOTICE} ?? ''),
			'blacklist' => (int) ($row->{OpatrovatelkaTableMap::COL_BLACKLIST} ?? 0),
			'firstContactUserId' => (int) ($row->{OpatrovatelkaTableMap::COL_FIRST_CONTACT_USER_ID} ?? 0),
			'about' => (string) ($row->{OpatrovatelkaTableMap::COL_ABOUT} ?? ''),
			'allergy' => (int) ($row->{OpatrovatelkaTableMap::COL_ALLERGY} ?? 0),
			'allergyDetail' => (string) ($row->{OpatrovatelkaTableMap::COL_ALLERGY_DETAIL} ?? ''),
			'education' => (int) ($row->{OpatrovatelkaTableMap::COL_EDUCATION} ?? 0),
			'course' => (int) ($row->{OpatrovatelkaTableMap::COL_COURSE} ?? 0),
			'courseDetail' => (string) ($row->{OpatrovatelkaTableMap::COL_COURSE_DETAIL} ?? ''),
			'readyDrive' => (int) ($row->{OpatrovatelkaTableMap::COL_READY_DRIVE} ?? 0),
			'howLongWork' => (string) ($row->{OpatrovatelkaTableMap::COL_HOW_LONG_WORK} ?? ''),
			'howLongWorkGerman' => (string) ($row->{OpatrovatelkaTableMap::COL_HOW_LONG_WORK_GERMAN} ?? ''),
			'languageSkills' => (int) ($row->{OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS} ?? 0),
			'languageSkillsOther' => (string) ($row->{OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS_OTHER} ?? ''),
			'dailyCare' => (int) ($row->{OpatrovatelkaTableMap::COL_DAILY_CARE} ?? 0),
			'hourlyCare' => (int) ($row->{OpatrovatelkaTableMap::COL_HOURLY_CARE} ?? 0),
			'timeScale' => (string) ($row->{OpatrovatelkaTableMap::COL_TIME_SCALE} ?? ''),
			'workPlace' => (string) ($row->{OpatrovatelkaTableMap::COL_WORK_PLACE} ?? ''),
			'workDescription' => (string) ($row->{OpatrovatelkaTableMap::COL_WORK_DESCRIPTION} ?? ''),
			'generalActivities' => (string) ($row->{OpatrovatelkaTableMap::COL_GENERAL_ACTIVITIES} ?? ''),
			'ratingAgency' => (string) ($row->{OpatrovatelkaTableMap::COL_RATING_AGENCY} ?? ''),
			'profilShowContact' => (int) ($row->{OpatrovatelkaTableMap::COL_PROFIL_SHOW_CONTACT} ?? 0),
			'type' => (int) ($row->{OpatrovatelkaTableMap::COL_TYPE} ?? PersonType::BABYSITTER->value),
			'jobPositionInterest' => (string) ($row->{OpatrovatelkaTableMap::COL_JOB_POSITION_INTEREST} ?? ''),
			'workShoes' => (int) ($row->{OpatrovatelkaTableMap::COL_WORK_SHOES} ?? 0),
			'shoeSize' => (string) ($row->{OpatrovatelkaTableMap::COL_SHOE_SIZE} ?? ''),
			'germanTaxId' => (string) ($row->{OpatrovatelkaTableMap::COL_GERMAN_TAX_ID} ?? ''),
			'accommodationType' => (int) ($row->{OpatrovatelkaTableMap::COL_ACCOMMODATION_TYPE} ?? 0),
		];
	}

	/**
	 * @return list<array{id:int,clientNumber:string,name:string,surname:string,birthday:?\DateTimeImmutable,age:?int,
	 *     pohlavieId:int,pohlavieLabel:string,countryId:int,countryImage:string,
	 *     agencyId:int,agencyName:string,statusId:int,statusLabel:string,statusColor:string,
	 *     image:string}>
	 */
	public function findBabysitterRows(
		int $page,
		int $itemsPerPage,
		?int $countryId,
		?int $languageSkillId,
		?int $workingStatusId,
		?int $genderId,
		?int $driverLicence,
		?int $smokerTypeId,
		?int $agencyId,
		?int $statusId,
		?string $firstLetter,
		int &$pageCount,
		int &$totalCount,
	): array
	{
		return $this->findRowsByType(
			PersonType::BABYSITTER,
			$page,
			$itemsPerPage,
			$countryId,
			$languageSkillId,
			$workingStatusId,
			$genderId,
			$driverLicence,
			$smokerTypeId,
			$agencyId,
			$statusId,
			$firstLetter,
			$pageCount,
			$totalCount,
		);
	}

	/**
	 * @return list<array{id:int,clientNumber:string,name:string,surname:string,birthday:?\DateTimeImmutable,age:?int,
	 *     pohlavieId:int,pohlavieLabel:string,countryId:int,countryImage:string,
	 *     agencyId:int,agencyName:string,statusId:int,statusLabel:string,statusColor:string,
	 *     image:string}>
	 */
	public function findWorkerRows(
		int $page,
		int $itemsPerPage,
		?int $countryId,
		?int $languageSkillId,
		?int $workingStatusId,
		?int $genderId,
		?int $driverLicence,
		?int $smokerTypeId,
		?int $agencyId,
		?int $statusId,
		?string $firstLetter,
		int &$pageCount,
		int &$totalCount,
	): array
	{
		return $this->findRowsByType(
			PersonType::WORKER,
			$page,
			$itemsPerPage,
			$countryId,
			$languageSkillId,
			$workingStatusId,
			$genderId,
			$driverLicence,
			$smokerTypeId,
			$agencyId,
			$statusId,
			$firstLetter,
			$pageCount,
			$totalCount,
		);
	}

	/**
	 * @return list<array{id:int,clientNumber:string,name:string,surname:string,birthday:?\DateTimeImmutable,age:?int,
	 *     pohlavieId:int,pohlavieLabel:string,countryId:int,countryImage:string,
	 *     agencyId:int,agencyName:string,statusId:int,statusLabel:string,statusColor:string,
	 *     image:string}>
	 */
	private function findRowsByType(
		PersonType $type,
		int $page,
		int $itemsPerPage,
		?int $countryId,
		?int $languageSkillId,
		?int $workingStatusId,
		?int $genderId,
		?int $driverLicence,
		?int $smokerTypeId,
		?int $agencyId,
		?int $statusId,
		?string $firstLetter,
		int &$pageCount,
		int &$totalCount,
	): array
	{
		$o = OpatrovatelkaTableMap::TABLE_NAME;
		$c = CountryTableMap::TABLE_NAME;
		$a = AgencyTableMap::TABLE_NAME;
		$s = StatusBabysitterTableMap::TABLE_NAME;
		$g = PohlavieTableMap::TABLE_NAME;

		$where = [
			"$o." . OpatrovatelkaTableMap::COL_ACTIVE . ' = ?',
			"$o." . OpatrovatelkaTableMap::COL_TYPE . ' = ?',
		];
		$params = [1, $type->value];

		if ($countryId !== null) {
			$where[] = "$o." . OpatrovatelkaTableMap::COL_COUNTRY . ' = ?';
			$params[] = $countryId;
		}
		if ($languageSkillId !== null) {
			$where[] = "$o." . OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS . ' = ?';
			$params[] = $languageSkillId;
		}
		if ($workingStatusId !== null) {
			$where[] = "$o." . OpatrovatelkaTableMap::COL_WORKING_STATUS . ' = ?';
			$params[] = $workingStatusId;
		}
		if ($genderId !== null) {
			$where[] = "$o." . OpatrovatelkaTableMap::COL_POHLAVIE . ' = ?';
			$params[] = $genderId;
		}
		if ($driverLicence !== null) {
			$where[] = "$o." . OpatrovatelkaTableMap::COL_DRIVING_LICENCE . ' = ?';
			$params[] = $driverLicence;
		}
		if ($smokerTypeId !== null) {
			$where[] = "$o." . OpatrovatelkaTableMap::COL_SMOKER . ' = ?';
			$params[] = $smokerTypeId;
		}
		if ($agencyId !== null) {
			$where[] = "$o." . OpatrovatelkaTableMap::COL_AGENCY_ID . ' = ?';
			$params[] = $agencyId;
		}
		if ($statusId !== null) {
			$where[] = "$o." . OpatrovatelkaTableMap::COL_STATUS . ' = ?';
			$params[] = $statusId;
		}
		if ($firstLetter !== null && $firstLetter !== '') {
			$where[] = "$o." . OpatrovatelkaTableMap::COL_SURNAME . ' LIKE ?';
			$params[] = $firstLetter . '%';
		}

		$whereSql = implode(' AND ', $where);
		$totalCount = (int) $this->database->query(
			"SELECT COUNT(*) FROM $o WHERE $whereSql",
			...$params,
		)->fetchField();
		$pageCount = max(1, (int) ceil($totalCount / max(1, $itemsPerPage)));
		$page = min(max(1, $page), $pageCount);
		$offset = ($page - 1) * max(1, $itemsPerPage);

		$sql = "
			SELECT
				$o." . OpatrovatelkaTableMap::COL_ID . " AS id,
				$o." . OpatrovatelkaTableMap::COL_CLIENT_NUMBER . " AS client_number,
				$o." . OpatrovatelkaTableMap::COL_NAME . " AS name,
				$o." . OpatrovatelkaTableMap::COL_SURNAME . " AS surname,
				$o." . OpatrovatelkaTableMap::COL_BIRTHDAY . " AS birthday,
				$o." . OpatrovatelkaTableMap::COL_IMAGE . " AS image,
				$o." . OpatrovatelkaTableMap::COL_POHLAVIE . " AS pohlavie_id,
				$g." . PohlavieTableMap::COL_POHLAVIE . " AS pohlavie_label,
				$o." . OpatrovatelkaTableMap::COL_COUNTRY . " AS country_id,
				$c." . CountryTableMap::COL_IMAGE . " AS country_image,
				$o." . OpatrovatelkaTableMap::COL_AGENCY_ID . " AS agency_id,
				$a." . AgencyTableMap::COL_NAME . " AS agency_name,
				$o." . OpatrovatelkaTableMap::COL_STATUS . " AS status_id,
				$s." . StatusBabysitterTableMap::COL_STATUS . " AS status_label,
				$s." . StatusBabysitterTableMap::COL_COLOR . " AS status_color
			FROM $o
			LEFT JOIN $c ON $c." . CountryTableMap::COL_ID . " = $o." . OpatrovatelkaTableMap::COL_COUNTRY . "
			LEFT JOIN $a ON $a." . AgencyTableMap::COL_ID . " = $o." . OpatrovatelkaTableMap::COL_AGENCY_ID . "
			LEFT JOIN $s ON $s." . StatusBabysitterTableMap::COL_ID . " = $o." . OpatrovatelkaTableMap::COL_STATUS . "
			LEFT JOIN $g ON $g." . PohlavieTableMap::COL_ID . " = $o." . OpatrovatelkaTableMap::COL_POHLAVIE . "
			WHERE $whereSql
			ORDER BY $o." . OpatrovatelkaTableMap::COL_ID . " DESC
			LIMIT ? OFFSET ?
		";
		$queryParams = [...$params, max(1, $itemsPerPage), $offset];
		$rows = $this->database->query($sql, ...$queryParams)->fetchAll();

		return array_map(
			function ($row): array {
				$birthday = $this->dateService->tryCreateFromDb($row->birthday !== null ? (string) $row->birthday : null);

				return [
					'id' => (int) $row->id,
					'clientNumber' => (string) ($row->client_number ?? ''),
					'name' => (string) ($row->name ?? ''),
					'surname' => (string) ($row->surname ?? ''),
					'birthday' => $birthday,
					'age' => self::computeAge($birthday),
					'pohlavieId' => (int) ($row->pohlavie_id ?? 0),
					'pohlavieLabel' => (string) ($row->pohlavie_label ?? ''),
					'countryId' => (int) ($row->country_id ?? 0),
					'countryImage' => (string) ($row->country_image ?? ''),
					'agencyId' => (int) ($row->agency_id ?? 0),
					'agencyName' => (string) ($row->agency_name ?? ''),
					'statusId' => (int) ($row->status_id ?? 0),
					'statusLabel' => (string) ($row->status_label ?? ''),
					'statusColor' => (string) ($row->status_color ?? ''),
					'image' => (string) ($row->image ?? ''),
				];
			},
			$rows,
		);
	}

	/**
	 * @return list<int>
	 */
	public function findDiseaseIds(int $babysitterId): array
	{
		return $this->findJunctionIds(BabysitterDiseaseTableMap::TABLE_NAME, BabysitterDiseaseTableMap::COL_BABYSITTER_ID, BabysitterDiseaseTableMap::COL_DISEASE_ID, $babysitterId);
	}

	/**
	 * @return list<int>
	 */
	public function findQualificationIds(int $babysitterId): array
	{
		return $this->findJunctionIds(BabysitterQualificationTableMap::TABLE_NAME, BabysitterQualificationTableMap::COL_BABYSITTER_ID, BabysitterQualificationTableMap::COL_WORK_POSITION_ID, $babysitterId);
	}

	/**
	 * @return list<int>
	 */
	public function findPreferenceIds(int $babysitterId): array
	{
		return $this->findJunctionIds(BabysitterPositionPreferenceTableMap::TABLE_NAME, BabysitterPositionPreferenceTableMap::COL_BABYSITTER_ID, BabysitterPositionPreferenceTableMap::COL_WORK_POSITION_ID, $babysitterId);
	}

	public function updateImage(int $id, string $image): void
	{
		$this->update($id, [
			OpatrovatelkaTableMap::COL_IMAGE => $image,
		]);
	}

	public function createTurnusForBabysitter(int $babysitterId, int $userId): int
	{
		$babysitter = $this->getItem($babysitterId);
		if ($babysitter === null) {
			throw new \RuntimeException('Babysitter row was not found.');
		}

		$row = $this->database->table(TurnusTableMap::TABLE_NAME)->insert([
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_AGENCY_ID => (int) ($babysitter->{OpatrovatelkaTableMap::COL_AGENCY_ID} ?? 0),
			TurnusTableMap::COL_DATE_CREATED => date('Y-m-d'),
			TurnusTableMap::COL_USER_CREATED => $userId,
		]);

		if (!$row instanceof \Nette\Database\Table\ActiveRow) {
			throw new \RuntimeException('Turnus row was not created.');
		}

		return (int) $row->{TurnusTableMap::COL_ID};
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function findTurnusRowsForBabysitter(int $babysitterId): array
	{
		$t = TurnusTableMap::TABLE_NAME;
		$st = StatusTurnusTableMap::TABLE_NAME;
		$f = FamilyTableMap::TABLE_NAME;
		$b = OpatrovatelkaTableMap::TABLE_NAME;
		$wp = SelectWorkPositionTableMap::TABLE_NAME;
		$fa = StatusFaTableMap::TABLE_NAME;

		$sql = "
			SELECT
				$t." . TurnusTableMap::COL_ID . " AS id,
				$t." . TurnusTableMap::COL_STATUS . " AS status_id,
				$t." . TurnusTableMap::COL_INVOICE_STATUS . " AS invoice_status_id,
				$fa." . StatusFaTableMap::COL_STATUS . " AS invoice_status_label,
				$f." . FamilyTableMap::COL_STATE . " AS family_state,
				$t." . TurnusTableMap::COL_DATE_FROM . " AS date_from,
				$t." . TurnusTableMap::COL_DATE_TO . " AS date_to,
				$t." . TurnusTableMap::COL_FAMILY_ID . " AS family_id,
				$t." . TurnusTableMap::COL_BABYSITTER_ID . " AS babysitter_id,
				$st." . StatusTurnusTableMap::COL_STATUS . " AS status,
				$st." . StatusTurnusTableMap::COL_COLOR . " AS status_color,
				$f." . FamilyTableMap::COL_NAME . " AS family_name,
				$f." . FamilyTableMap::COL_SURNAME . " AS family_surname,
				$f." . FamilyTableMap::COL_DELETED . " AS family_deleted,
				$f." . FamilyTableMap::COL_DE_PROJECT_NUMBER . " AS family_project_number,
				$b." . OpatrovatelkaTableMap::COL_NAME . " AS babysitter_name,
				$b." . OpatrovatelkaTableMap::COL_SURNAME . " AS babysitter_surname,
				$wp." . SelectWorkPositionTableMap::COL_POSITION . " AS work_position
			FROM $t
			LEFT JOIN $st ON $st." . StatusTurnusTableMap::COL_ID . " = $t." . TurnusTableMap::COL_STATUS . "
			LEFT JOIN $f ON $f." . FamilyTableMap::COL_ID . " = $t." . TurnusTableMap::COL_FAMILY_ID . "
			LEFT JOIN $b ON $b." . OpatrovatelkaTableMap::COL_ID . " = $t." . TurnusTableMap::COL_BABYSITTER_ID . "
			LEFT JOIN $wp ON $wp." . SelectWorkPositionTableMap::COL_ID . " = $t." . TurnusTableMap::COL_WORK_POSITION_ID . "
			LEFT JOIN $fa ON $fa." . StatusFaTableMap::COL_ID . " = $t." . TurnusTableMap::COL_INVOICE_STATUS . "
			WHERE $t." . TurnusTableMap::COL_BABYSITTER_ID . " = ?
				AND $t." . TurnusTableMap::COL_DELETED . " = 0
			ORDER BY
				CASE WHEN $t." . TurnusTableMap::COL_DATE_FROM . " IS NULL OR $t." . TurnusTableMap::COL_DATE_FROM . " = '0000-00-00' THEN 0 ELSE 1 END ASC,
				$t." . TurnusTableMap::COL_DATE_FROM . " DESC,
				$t." . TurnusTableMap::COL_ID . " DESC
		";

		return array_map(
			fn (Row $row): array => [
				'id' => (int) $row->id,
				'familyId' => (int) ($row->family_id ?? 0),
				'isFamilyDeleted' => (int) $row->family_deleted === 1,
				'babysitterId' => (int) ($row->babysitter_id ?? 0),
				'dateFrom' => $this->dateService->tryCreateFromDb((string) ($row->date_from ?? '')),
				'dateTo' => $this->dateService->tryCreateFromDb((string) ($row->date_to ?? '')),
				'status' => (string) ($row->status ?? ''),
				'statusColor' => (string) ($row->status_color ?? ''),
				'familyName' => trim((string) ($row->family_name ?? '') . ' ' . (string) ($row->family_surname ?? '')),
				'familyProjectNumber' => (string) ($row->family_project_number ?? ''),
				'babysitterName' => trim((string) ($row->babysitter_name ?? '') . ' ' . (string) ($row->babysitter_surname ?? '')),
				'workPosition' => (string) ($row->work_position ?? ''),
				'isInvoiceUnpaid' => $this->invoicePaymentStatusService->isInvoiceUnpaid(
					invoiceStatusId: (int) $row->invoice_status_id,
					turnusStatusId: (int) $row->status_id,
					babysitterId: (int) $row->babysitter_id,
					familyCountryId: (int) $row->family_state,
				),
				'invoiceStatusLabel' => trim((string) $row->invoice_status_label),
			],
			$this->database->query($sql, $babysitterId)->fetchAll(),
		);
	}

	/**
	 * Babysitters and workers offered in a turnus: all of them, the inactive ones too.
	 *
	 * @return array<int, string>
	 */
	public function findOptionsForTurnus(): array
	{
		return $this->createOptions($this->findAll(), 0, ', ');
	}

	/**
	 * Babysitters and workers offered in a task: active ones and the one already saved in the task.
	 *
	 * @return array<int, string>
	 */
	public function findOptionsForTodo(int $savedBabysitterId = 0): array
	{
		return $this->createOptions($this->findAll()->where(OpatrovatelkaTableMap::COL_ACTIVE, 1), $savedBabysitterId, ' ');
	}

	/**
	 * Babysitters offered in a proposal for a family: active, with a gender and a country filled in,
	 * and the one already saved in the proposal.
	 *
	 * @return array<int, string>
	 */
	public function findOptionsForProposal(int $savedBabysitterId = 0): array
	{
		return $this->createOptions(
			$this->findAll()
				->where(OpatrovatelkaTableMap::COL_ACTIVE, 1)
				->where(OpatrovatelkaTableMap::COL_TYPE, PersonType::BABYSITTER->value)
				->where(OpatrovatelkaTableMap::COL_POHLAVIE . ' > ?', 0)
				->where(OpatrovatelkaTableMap::COL_COUNTRY . ' > ?', 0),
			$savedBabysitterId,
			' ',
		);
	}

	/**
	 * @param Selection<ActiveRow> $babysitters
	 * @param int $savedId added to the end when the selection does not have it, 0 = nobody
	 * @return array<int, string>
	 */
	private function createOptions(Selection $babysitters, int $savedId, string $numberSeparator): array
	{
		$options = [0 => '---'];
		foreach ($babysitters->order(OpatrovatelkaTableMap::COL_SURNAME . ' ASC, ' . OpatrovatelkaTableMap::COL_NAME . ' ASC') as $row) {
			$options[(int) $row->{OpatrovatelkaTableMap::COL_ID}] = $this->formatOption($row, $numberSeparator);
		}

		$saved = $savedId > 0 && !isset($options[$savedId]) ? $this->getItem($savedId) : null;
		if ($saved !== null) {
			$options[$savedId] = $this->formatOption($saved, $numberSeparator);
		}

		return $options;
	}

	private function formatOption(ActiveRow $row, string $numberSeparator): string
	{
		return trim(
			$row->{OpatrovatelkaTableMap::COL_SURNAME} . ' ' . $row->{OpatrovatelkaTableMap::COL_NAME}
			. $numberSeparator . $row->{OpatrovatelkaTableMap::COL_CLIENT_NUMBER},
		);
	}

	private static function computeAge(?\DateTimeImmutable $birthday): ?int
	{
		if ($birthday === null) {
			return null;
		}

		return (int) $birthday->diff(new \DateTimeImmutable('today'))->format('%y');
	}

	/**
	 * @return list<int>
	 */
	private function findJunctionIds(string $table, string $ownerColumn, string $valueColumn, int $ownerId): array
	{
		$rows = $this->database->table($table)->where($ownerColumn, $ownerId)->fetchAll();

		return array_values(array_map(static fn ($row): int => (int) $row->{$valueColumn}, $rows));
	}
}
