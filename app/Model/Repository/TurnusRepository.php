<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Babysitter\BabysitterDetail;
use App\Model\DTO\Family\FamilyDetail;
use App\Model\DTO\Turnus\TurnusDetail;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Nette\Database\Table\ActiveRow;

class TurnusRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return TurnusTableMap::TABLE_NAME;
	}

	/**
	 * Detail of a turnus; a deleted one is not found.
	 */
	public function find(int $id): ?TurnusDetail
	{
		$row = $this->findAll()
			->where(TurnusTableMap::COL_ID, $id)
			->where(TurnusTableMap::COL_DELETED, 0)
			->fetch();
		if ($row === null) {
			return null;
		}

		$babysitterId = (int) $row->{TurnusTableMap::COL_BABYSITTER_ID};

		return new TurnusDetail(
			id: (int) $row->{TurnusTableMap::COL_ID},
			statusId: (int) $row->{TurnusTableMap::COL_STATUS},
			familyId: (int) $row->{TurnusTableMap::COL_FAMILY_ID},
			babysitterId: $babysitterId,
			workerType: $this->findWorkerType($babysitterId),
			agencyId: (int) $row->{TurnusTableMap::COL_AGENCY_ID},
			partnerId: (int) $row->{TurnusTableMap::COL_PARTNER_ID},
			userId: (int) $row->{TurnusTableMap::COL_USER_ID},
			createdByName: $this->findUserName((int) $row->{TurnusTableMap::COL_USER_CREATED}),
			dateCreated: $this->dateService->tryCreateFromDb((string) $row->{TurnusTableMap::COL_DATE_CREATED}),
			dateFrom: $this->dateService->tryCreateFromDb((string) $row->{TurnusTableMap::COL_DATE_FROM}),
			dateTo: $this->dateService->tryCreateFromDb((string) $row->{TurnusTableMap::COL_DATE_TO}),
			workingStatusId: (int) $row->{TurnusTableMap::COL_WORKING_STATUS},
			workPositionId: (int) $row->{TurnusTableMap::COL_WORK_POSITION_ID},
			statusA1Id: (int) $row->{TurnusTableMap::COL_STATUS_A1},
			preinvoiceNumber: (string) $row->{TurnusTableMap::COL_PREINVOICE_NUMBER},
			invoiceNumber: (string) $row->{TurnusTableMap::COL_INVOICE_NUMBER},
			invoiceStatusId: (int) $row->{TurnusTableMap::COL_INVOICE_STATUS},
			fee: (string) $row->{TurnusTableMap::COL_FEE},
			feeAg: (string) $row->{TurnusTableMap::COL_FEE_AG},
			feeBk: (string) $row->{TurnusTableMap::COL_FEE_BK},
			travelCostsArrival: (string) $row->{TurnusTableMap::COL_TRAVEL_COSTS_ARRIVAL},
			travelCostsDeparture: (string) $row->{TurnusTableMap::COL_TRAVEL_COSTS_DEPARTURE},
			travelExpenses: (string) $row->{TurnusTableMap::COL_TRAVEL_EXPENSES},
			bonus: (string) $row->{TurnusTableMap::COL_BONUS},
			holiday: (string) $row->{TurnusTableMap::COL_HOLIDAY},
			sva: (string) $row->{TurnusTableMap::COL_SVA},
			commissionComplet: (string) $row->{TurnusTableMap::COL_COMMISSION_COMPLET},
			commissionPartners: (string) $row->{TurnusTableMap::COL_COMMISSION_PARTNERS},
			paymentPeriodPartnerId: (int) $row->{TurnusTableMap::COL_PAYMENT_PERIOD_PARTNER},
			commission4ms: (string) $row->{TurnusTableMap::COL_COMMISSION_4MS},
			paymentPeriodId: (int) $row->{TurnusTableMap::COL_PAYMENT_PERIOD},
			remainingPayment: (string) $row->{TurnusTableMap::COL_REMAINING_PAYMENT},
			notice: (string) $row->{TurnusTableMap::COL_NOTICE},
			complaint: (string) $row->{TurnusTableMap::COL_COMPLAINT},
			complaintStatusId: (int) $row->{TurnusTableMap::COL_COMPLAINT_STATUS},
		);
	}

	public function createEmptyTurnus(int $userId): int
	{
		return $this->insertRow($userId, [
			TurnusTableMap::COL_USER_ID => $userId,
			TurnusTableMap::COL_ACTIVE => 1,
			TurnusTableMap::COL_DELETED => 0,
		]);
	}

	/**
	 * The turnus takes over the partner and the manager of the family.
	 */
	public function createForFamily(FamilyDetail $family, int $createdByUserId): int
	{
		return $this->insertRow($createdByUserId, [
			TurnusTableMap::COL_FAMILY_ID => $family->id,
			TurnusTableMap::COL_PARTNER_ID => $family->partnerId,
			TurnusTableMap::COL_USER_ID => $family->userId,
		]);
	}

	/**
	 * The turnus takes over the agency of the babysitter or worker.
	 */
	public function createForBabysitter(BabysitterDetail $babysitter, int $createdByUserId): int
	{
		return $this->insertRow($createdByUserId, [
			TurnusTableMap::COL_BABYSITTER_ID => $babysitter->id,
			TurnusTableMap::COL_AGENCY_ID => $babysitter->agencyId,
		]);
	}

	public function softDelete(int $id): bool
	{
		return $this->findAll()
			->where(TurnusTableMap::COL_ID, $id)
			->where(TurnusTableMap::COL_DELETED, 0)
			->update([TurnusTableMap::COL_DELETED => 1]) === 1;
	}

	public function isDeleted(int $id): bool
	{
		return $this->findAll()
			->where(TurnusTableMap::COL_ID, $id)
			->where(TurnusTableMap::COL_DELETED, 1)
			->fetch() !== null;
	}

	/**
	 * A turnus of a deleted family stays deleted: nothing would lead from it to the family.
	 *
	 * @return bool false when there is no such deleted turnus or its family is deleted
	 */
	public function restore(int $id): bool
	{
		return $this->database->query(
			'UPDATE ' . TurnusTableMap::TABLE_NAME . ' t
			SET t.' . TurnusTableMap::COL_DELETED . ' = 0
			WHERE t.' . TurnusTableMap::COL_ID . ' = ?
				AND t.' . TurnusTableMap::COL_DELETED . ' = 1
				AND NOT EXISTS (
					SELECT 1
					FROM ' . FamilyTableMap::TABLE_NAME . ' f
					WHERE f.' . FamilyTableMap::COL_ID . ' = t.' . TurnusTableMap::COL_FAMILY_ID . '
						AND f.' . FamilyTableMap::COL_DELETED . ' = 1
				)',
			$id,
		)->getRowCount() === 1;
	}

	/**
	 * @param array<string, int> $data
	 */
	private function insertRow(int $createdByUserId, array $data): int
	{
		$row = $this->insert($data + [
			TurnusTableMap::COL_DATE_CREATED => date('Y-m-d'),
			TurnusTableMap::COL_USER_CREATED => $createdByUserId,
		]);

		if (!$row instanceof ActiveRow) {
			throw new \RuntimeException('Turnus row was not created.');
		}

		return (int) $row->{TurnusTableMap::COL_ID};
	}

	private function findUserName(int $id): string
	{
		if ($id <= 0) {
			return '';
		}

		$row = $this->database->table(UserTableMap::TABLE_NAME)->get($id);
		if ($row === null) {
			return '';
		}

		return trim((string) $row->{UserTableMap::COL_NAME} . ' ' . (string) $row->{UserTableMap::COL_SECOND_NAME});
	}

	private function findWorkerType(int $babysitterId): ?PersonType
	{
		if ($babysitterId <= 0) {
			return null;
		}

		$row = $this->database->table(OpatrovatelkaTableMap::TABLE_NAME)->get($babysitterId);

		return $row === null ? null : PersonType::tryFrom((int) $row->{OpatrovatelkaTableMap::COL_TYPE});
	}
}
