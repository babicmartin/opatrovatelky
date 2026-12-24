<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Babysitter\BabysitterDetail;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Table\BabysitterDiseaseTableMap;
use App\Model\Table\BabysitterPositionPreferenceTableMap;
use App\Model\Table\BabysitterQualificationTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TurnusTableMap;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;

class BabysitterRepository extends BaseRepository
{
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
	 * Detail of a babysitter or a worker; an inactive one is not found.
	 */
	public function find(int $id): ?BabysitterDetail
	{
		$row = $this->findAll()
			->where(OpatrovatelkaTableMap::COL_ID, $id)
			->where(OpatrovatelkaTableMap::COL_ACTIVE, 1)
			->fetch();

		return $row === null ? null : new BabysitterDetail(
			id: (int) $row->{OpatrovatelkaTableMap::COL_ID},
			type: PersonType::tryFrom((int) $row->{OpatrovatelkaTableMap::COL_TYPE}),
			clientNumber: (string) $row->{OpatrovatelkaTableMap::COL_CLIENT_NUMBER},
			name: (string) $row->{OpatrovatelkaTableMap::COL_NAME},
			surname: (string) $row->{OpatrovatelkaTableMap::COL_SURNAME},
			genderId: (int) $row->{OpatrovatelkaTableMap::COL_POHLAVIE},
			countryId: (int) $row->{OpatrovatelkaTableMap::COL_COUNTRY},
			statusId: (int) $row->{OpatrovatelkaTableMap::COL_STATUS},
			birthday: $this->dateService->tryCreateFromDb((string) $row->{OpatrovatelkaTableMap::COL_BIRTHDAY}),
			image: (string) $row->{OpatrovatelkaTableMap::COL_IMAGE},
			smokerId: (int) $row->{OpatrovatelkaTableMap::COL_SMOKER},
			height: (string) $row->{OpatrovatelkaTableMap::COL_HEIGHT},
			weight: (string) $row->{OpatrovatelkaTableMap::COL_WEIGHT},
			phone: (string) $row->{OpatrovatelkaTableMap::COL_PHONE},
			phone2: (string) $row->{OpatrovatelkaTableMap::COL_PHONE2},
			email: (string) $row->{OpatrovatelkaTableMap::COL_EMAIL},
			drivingLicenceId: (int) $row->{OpatrovatelkaTableMap::COL_DRIVING_LICENCE},
			city: (string) $row->{OpatrovatelkaTableMap::COL_CITY},
			street: (string) $row->{OpatrovatelkaTableMap::COL_STREET},
			postalCode: (string) $row->{OpatrovatelkaTableMap::COL_POSTAL_CODE},
			workingStatusId: (int) $row->{OpatrovatelkaTableMap::COL_WORKING_STATUS},
			agencyId: (int) $row->{OpatrovatelkaTableMap::COL_AGENCY_ID},
			contactPersonName: (string) $row->{OpatrovatelkaTableMap::COL_CONTACT_PERSON_NAME},
			contactPersonPhone: (string) $row->{OpatrovatelkaTableMap::COL_CONTACT_PERSON_PHONE},
			requirements: (string) $row->{OpatrovatelkaTableMap::COL_REQUIREMENTS},
			notice: (string) $row->{OpatrovatelkaTableMap::COL_NOTICE},
			blacklist: (int) $row->{OpatrovatelkaTableMap::COL_BLACKLIST},
			firstContactUserId: (int) $row->{OpatrovatelkaTableMap::COL_FIRST_CONTACT_USER_ID},
			about: (string) $row->{OpatrovatelkaTableMap::COL_ABOUT},
			allergy: (int) $row->{OpatrovatelkaTableMap::COL_ALLERGY},
			allergyDetail: (string) $row->{OpatrovatelkaTableMap::COL_ALLERGY_DETAIL},
			educationId: (int) $row->{OpatrovatelkaTableMap::COL_EDUCATION},
			course: (int) $row->{OpatrovatelkaTableMap::COL_COURSE},
			courseDetail: (string) $row->{OpatrovatelkaTableMap::COL_COURSE_DETAIL},
			readyDrive: (int) $row->{OpatrovatelkaTableMap::COL_READY_DRIVE},
			howLongWork: (string) $row->{OpatrovatelkaTableMap::COL_HOW_LONG_WORK},
			howLongWorkGerman: (string) $row->{OpatrovatelkaTableMap::COL_HOW_LONG_WORK_GERMAN},
			languageSkillId: (int) $row->{OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS},
			languageSkillsOther: (string) $row->{OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS_OTHER},
			dailyCare: (int) $row->{OpatrovatelkaTableMap::COL_DAILY_CARE},
			hourlyCare: (int) $row->{OpatrovatelkaTableMap::COL_HOURLY_CARE},
			timeScale: (string) $row->{OpatrovatelkaTableMap::COL_TIME_SCALE},
			workPlace: (string) $row->{OpatrovatelkaTableMap::COL_WORK_PLACE},
			workDescription: (string) $row->{OpatrovatelkaTableMap::COL_WORK_DESCRIPTION},
			generalActivities: (string) $row->{OpatrovatelkaTableMap::COL_GENERAL_ACTIVITIES},
			ratingAgency: (string) $row->{OpatrovatelkaTableMap::COL_RATING_AGENCY},
			profilShowContact: (int) $row->{OpatrovatelkaTableMap::COL_PROFIL_SHOW_CONTACT},
			jobPositionInterest: (string) $row->{OpatrovatelkaTableMap::COL_JOB_POSITION_INTEREST},
			workShoes: (int) $row->{OpatrovatelkaTableMap::COL_WORK_SHOES},
			shoeSize: (string) $row->{OpatrovatelkaTableMap::COL_SHOE_SIZE},
			germanTaxId: (string) $row->{OpatrovatelkaTableMap::COL_GERMAN_TAX_ID},
			accommodationTypeId: (int) $row->{OpatrovatelkaTableMap::COL_ACCOMMODATION_TYPE},
			hhsStartDate: $this->dateService->tryCreateFromDb((string) $row->{OpatrovatelkaTableMap::COL_HHS_START_DATE}),
			hhsNightWork: $row->{OpatrovatelkaTableMap::COL_HHS_NIGHT_WORK},
			hhsAdditionalNotes: $row->{OpatrovatelkaTableMap::COL_HHS_ADDITIONAL_NOTES},
			hhsMonthlyCosts: $row->{OpatrovatelkaTableMap::COL_HHS_MONTHLY_COSTS},
			hhsTravelCosts: $row->{OpatrovatelkaTableMap::COL_HHS_TRAVEL_COSTS},
			hhsHolidaySupplement: $row->{OpatrovatelkaTableMap::COL_HHS_HOLIDAY_SUPPLEMENT},
			hhsCreatedByName: $row->{OpatrovatelkaTableMap::COL_HHS_CREATED_BY_NAME},
			hhsContactPhone: $row->{OpatrovatelkaTableMap::COL_HHS_CONTACT_PHONE},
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

	/**
	 * @return list<int>
	 */
	private function findJunctionIds(string $table, string $ownerColumn, string $valueColumn, int $ownerId): array
	{
		$rows = $this->database->table($table)->where($ownerColumn, $ownerId)->fetchAll();

		return array_values(array_map(static fn ($row): int => (int) $row->{$valueColumn}, $rows));
	}
}
