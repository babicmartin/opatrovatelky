<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Family\FamilyDetail;
use App\Model\Enum\Family\FamilyType;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\TurnusTableMap;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;

class FamilyRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return FamilyTableMap::TABLE_NAME;
	}

	public function createEmptyFamily(): int
	{
		$row = $this->insert([
			FamilyTableMap::COL_TYPE => FamilyType::FAMILY->value,
		]);

		if (!$row instanceof \Nette\Database\Table\ActiveRow) {
			throw new \RuntimeException('Family row was not created.');
		}

		return (int) $row->{FamilyTableMap::COL_ID};
	}

	public function createEmptyProject(): int
	{
		$row = $this->insert([
			FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value,
		]);

		if (!$row instanceof \Nette\Database\Table\ActiveRow) {
			throw new \RuntimeException('Project row was not created.');
		}

		return (int) $row->{FamilyTableMap::COL_ID};
	}

	/**
	 * Detail of a family or a project; a deleted one is not found.
	 */
	public function find(int $id): ?FamilyDetail
	{
		$row = $this->findAll()
			->where(FamilyTableMap::COL_ID, $id)
			->where(FamilyTableMap::COL_DELETED, 0)
			->fetch();

		return $row === null ? null : new FamilyDetail(
			id: (int) $row->{FamilyTableMap::COL_ID},
			type: FamilyType::tryFrom((int) $row->{FamilyTableMap::COL_TYPE}) ?? FamilyType::FAMILY,
			clientNumber: (string) $row->{FamilyTableMap::COL_CLIENT_NUMBER},
			name: (string) $row->{FamilyTableMap::COL_NAME},
			surname: (string) $row->{FamilyTableMap::COL_SURNAME},
			street: (string) $row->{FamilyTableMap::COL_STREET},
			streetNumber: (string) $row->{FamilyTableMap::COL_STREET_NUMBER},
			psc: (string) $row->{FamilyTableMap::COL_PSC},
			city: (string) $row->{FamilyTableMap::COL_CITY},
			countryId: (int) $row->{FamilyTableMap::COL_STATE},
			phone: (string) $row->{FamilyTableMap::COL_PHONE},
			dateStart: $this->dateService->tryCreateFromDb((string) $row->{FamilyTableMap::COL_DATE_START}),
			dateTo: $this->dateService->tryCreateFromDb((string) $row->{FamilyTableMap::COL_DATE_TO}),
			statusId: (int) $row->{FamilyTableMap::COL_STATUS},
			personName: (string) $row->{FamilyTableMap::COL_PERSON_NAME},
			personSurname: (string) $row->{FamilyTableMap::COL_PERSON_SURNAME},
			personPhone: (string) $row->{FamilyTableMap::COL_PERSON_PHONE},
			personEmail: (string) $row->{FamilyTableMap::COL_PERSON_EMAIL},
			patientPhone: (string) $row->{FamilyTableMap::COL_PATIENT_PHONE},
			notice: (string) $row->{FamilyTableMap::COL_NOTICE},
			billing: (string) $row->{FamilyTableMap::COL_BILLING},
			partnerId: (int) $row->{FamilyTableMap::COL_PARTNER_ID},
			userId: (int) $row->{FamilyTableMap::COL_USER_ID},
			acquiredByUserId: (int) $row->{FamilyTableMap::COL_ACQUIRED_BY_USER_ID},
			orderStatusId: (int) $row->{FamilyTableMap::COL_ORDER_STATUS},
			contractStatusId: (int) $row->{FamilyTableMap::COL_CONTRACT_STATUS},
			companyName: (string) $row->{FamilyTableMap::COL_COMPANY_NAME},
			employer: (string) $row->{FamilyTableMap::COL_EMPLOYER},
			accommodationAddress: (string) $row->{FamilyTableMap::COL_ACCOMMODATION_ADDRESS},
			deProjectNumber: (string) $row->{FamilyTableMap::COL_DE_PROJECT_NUMBER},
			projectDescription: (string) $row->{FamilyTableMap::COL_PROJECT_DESCRIPTION},
			projectPositions: (string) $row->{FamilyTableMap::COL_PROJECT_POSITIONS},
			projectAvailablePositions: (string) $row->{FamilyTableMap::COL_PROJECT_AVAILABLE_POSITIONS},
			workStatusStaffId: (int) $row->{FamilyTableMap::COL_WORK_STATUS_STAFF},
		);
	}

	/**
	 * A deleted family stays as it was, its detail cannot be opened.
	 */
	public function generateClientNumberIfMissing(int $id): void
	{
		$row = $this->findAll()
			->where(FamilyTableMap::COL_ID, $id)
			->where(FamilyTableMap::COL_DELETED, 0)
			->fetch();
		if ($row === null || (string) ($row->{FamilyTableMap::COL_CLIENT_NUMBER} ?? '') !== '') {
			return;
		}

		$prefix = 'KN' . date('y');
		$index = 1;
		do {
			$clientNumber = $prefix . str_pad((string) $index, 3, '0', STR_PAD_LEFT);
			$exists = $this->findAll()
				->where(FamilyTableMap::COL_CLIENT_NUMBER, $clientNumber)
				->fetch() !== null;
			$index++;
		} while ($exists);

		$this->update($id, [
			FamilyTableMap::COL_CLIENT_NUMBER => $clientNumber,
		]);
	}

	public function createTurnusForFamily(int $familyId, int $userId): int
	{
		$family = $this->getItem($familyId);
		if ($family === null) {
			throw new \RuntimeException('Family row was not found.');
		}

		$row = $this->database->table(TurnusTableMap::TABLE_NAME)->insert([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_PARTNER_ID => (int) ($family->{FamilyTableMap::COL_PARTNER_ID} ?? 0),
			TurnusTableMap::COL_DATE_CREATED => date('Y-m-d'),
			TurnusTableMap::COL_USER_CREATED => $userId,
			TurnusTableMap::COL_USER_ID => (int) ($family->{FamilyTableMap::COL_USER_ID} ?? 0),
		]);

		if (!$row instanceof \Nette\Database\Table\ActiveRow) {
			throw new \RuntimeException('Turnus row was not created.');
		}

		return (int) $row->{TurnusTableMap::COL_ID};
	}

	/**
	 * Any turnus that is not deleted keeps the family, also one without a start date.
	 */
	public function canDeleteFamily(int $familyId): bool
	{
		return $this->database->table(TurnusTableMap::TABLE_NAME)
			->where(TurnusTableMap::COL_FAMILY_ID, $familyId)
			->where(TurnusTableMap::COL_DELETED, 0)
			->count('*') === 0;
	}

	public function softDeleteIfNoTurnus(int $familyId): void
	{
		if (!$this->canDeleteFamily($familyId)) {
			throw new \RuntimeException('Family has turnus rows and cannot be deleted.');
		}

		$this->update($familyId, [
			FamilyTableMap::COL_DELETED => 1,
		]);
	}

	/**
	 * Whether the detail of the family or project can be opened; a deleted one cannot.
	 */
	public function exists(int $id): bool
	{
		return $this->findAll()
			->where(FamilyTableMap::COL_ID, $id)
			->where(FamilyTableMap::COL_DELETED, 0)
			->fetch() !== null;
	}

	/**
	 * @return bool false when there is no such deleted family or project
	 */
	public function restore(int $id): bool
	{
		return $this->findAll()
			->where(FamilyTableMap::COL_ID, $id)
			->where(FamilyTableMap::COL_DELETED, 1)
			->update([FamilyTableMap::COL_DELETED => 0]) === 1;
	}

	/**
	 * Families offered in a turnus: all that are not deleted and the one already saved in the turnus.
	 *
	 * @return array<int, string>
	 */
	public function findOptionsForTurnus(int $savedFamilyId = 0): array
	{
		return $this->createOptions($this->findAll(), $savedFamilyId, ', ');
	}

	/**
	 * Families offered in a task: active ones that are not deleted and the one already saved in the task.
	 *
	 * @return array<int, string>
	 */
	public function findOptionsForTodo(int $savedFamilyId = 0): array
	{
		return $this->createOptions($this->findAll()->where(FamilyTableMap::COL_ACTIVE, 1), $savedFamilyId, ' ');
	}

	/**
	 * @param Selection<ActiveRow> $families
	 * @param int $savedId added to the end when the selection does not have it, 0 = nobody
	 * @return array<int, string>
	 */
	private function createOptions(Selection $families, int $savedId, string $numberSeparator): array
	{
		$options = [0 => '---'];
		foreach ($families->where(FamilyTableMap::COL_DELETED, 0)->order(FamilyTableMap::COL_SURNAME . ' ASC, ' . FamilyTableMap::COL_NAME . ' ASC') as $row) {
			$options[(int) $row->{FamilyTableMap::COL_ID}] = $this->formatOption($row, $numberSeparator);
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
			$row->{FamilyTableMap::COL_SURNAME} . ' ' . $row->{FamilyTableMap::COL_NAME}
			. $numberSeparator . $row->{FamilyTableMap::COL_CLIENT_NUMBER},
		) . ((int) $row->{FamilyTableMap::COL_DELETED} === 1 ? ' (zmazaná)' : '');
	}
}
