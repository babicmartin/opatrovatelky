<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Enum\Family\FamilyType;
use App\Model\Service\Turnus\TurnusInvoicePaymentStatusService;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\SelectWorkPositionTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\StatusTurnusTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;

class FamilyRepository extends BaseRepository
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
	 * @return array<string, mixed>|null
	 */
	public function findUpdateRow(int $id): ?array
	{
		$row = $this->findAll()
			->where(FamilyTableMap::COL_ID, $id)
			->where(FamilyTableMap::COL_DELETED, 0)
			->fetch();

		if ($row === null) {
			return null;
		}

		return [
			'id' => (int) $row->{FamilyTableMap::COL_ID},
			'clientNumber' => (string) ($row->{FamilyTableMap::COL_CLIENT_NUMBER} ?? ''),
			'name' => (string) ($row->{FamilyTableMap::COL_NAME} ?? ''),
			'surname' => (string) ($row->{FamilyTableMap::COL_SURNAME} ?? ''),
			'street' => (string) ($row->{FamilyTableMap::COL_STREET} ?? ''),
			'streetNumber' => (string) ($row->{FamilyTableMap::COL_STREET_NUMBER} ?? ''),
			'psc' => (string) ($row->{FamilyTableMap::COL_PSC} ?? ''),
			'city' => (string) ($row->{FamilyTableMap::COL_CITY} ?? ''),
			'state' => (int) ($row->{FamilyTableMap::COL_STATE} ?? 0),
			'phone' => (string) ($row->{FamilyTableMap::COL_PHONE} ?? ''),
			'personEmail' => (string) ($row->{FamilyTableMap::COL_PERSON_EMAIL} ?? ''),
			'dateStart' => $this->dateService->tryCreateFromDb((string) ($row->{FamilyTableMap::COL_DATE_START} ?? '')),
			'dateTo' => $this->dateService->tryCreateFromDb((string) ($row->{FamilyTableMap::COL_DATE_TO} ?? '')),
			'status' => (int) ($row->{FamilyTableMap::COL_STATUS} ?? 0),
			'personName' => (string) ($row->{FamilyTableMap::COL_PERSON_NAME} ?? ''),
			'personSurname' => (string) ($row->{FamilyTableMap::COL_PERSON_SURNAME} ?? ''),
			'personPhone' => (string) ($row->{FamilyTableMap::COL_PERSON_PHONE} ?? ''),
			'notice' => (string) ($row->{FamilyTableMap::COL_NOTICE} ?? ''),
			'billing' => (string) ($row->{FamilyTableMap::COL_BILLING} ?? ''),
			'partnerId' => (int) ($row->{FamilyTableMap::COL_PARTNER_ID} ?? 0),
			'userId' => (int) ($row->{FamilyTableMap::COL_USER_ID} ?? 0),
			'acquiredByUserId' => (int) ($row->{FamilyTableMap::COL_ACQUIRED_BY_USER_ID} ?? 0),
			'orderStatus' => (int) ($row->{FamilyTableMap::COL_ORDER_STATUS} ?? 0),
			'contractStatus' => (int) ($row->{FamilyTableMap::COL_CONTRACT_STATUS} ?? 0),
			'patientPhone' => (string) ($row->{FamilyTableMap::COL_PATIENT_PHONE} ?? ''),
			'type' => (int) ($row->{FamilyTableMap::COL_TYPE} ?? FamilyType::FAMILY->value),
			'companyName' => (string) ($row->{FamilyTableMap::COL_COMPANY_NAME} ?? ''),
			'employer' => (string) ($row->{FamilyTableMap::COL_EMPLOYER} ?? ''),
			'accommodationAddress' => (string) ($row->{FamilyTableMap::COL_ACCOMMODATION_ADDRESS} ?? ''),
			'deProjectNumber' => (string) ($row->{FamilyTableMap::COL_DE_PROJECT_NUMBER} ?? ''),
			'projectDescription' => (string) ($row->{FamilyTableMap::COL_PROJECT_DESCRIPTION} ?? ''),
			'projectPositions' => (string) ($row->{FamilyTableMap::COL_PROJECT_POSITIONS} ?? ''),
			'projectAvailablePositions' => (string) ($row->{FamilyTableMap::COL_PROJECT_AVAILABLE_POSITIONS} ?? ''),
			'workStatusStaff' => (int) ($row->{FamilyTableMap::COL_WORK_STATUS_STAFF} ?? 0),
		];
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
	 * @return list<array{id:int,clientNumber:string,name:string,surname:string,countryId:int,countryImage:string,personEmail:string,partnerId:int,partnerName:string,userId:int,userAcronym:string,userColor:string,statusId:int,statusLabel:string,statusColor:string}>
	 */
	public function findFamilyRows(
		int $page,
		int $itemsPerPage,
		?int $countryId,
		?int $statusId,
		?int $partnerId,
		?string $firstLetter,
		?string $city,
		?int $userId,
		int &$pageCount,
		int &$totalCount,
	): array
	{
		return $this->findRowsByType(
			FamilyType::FAMILY,
			$page,
			$itemsPerPage,
			$countryId,
			$statusId,
			$partnerId,
			$firstLetter,
			$city,
			$userId,
			$pageCount,
			$totalCount,
		);
	}

	/**
	 * @return list<array{id:int,clientNumber:string,name:string,surname:string,countryId:int,countryImage:string,personEmail:string,partnerId:int,partnerName:string,userId:int,userAcronym:string,userColor:string,statusId:int,statusLabel:string,statusColor:string}>
	 */
	public function findProjectRows(
		int $page,
		int $itemsPerPage,
		?int $countryId,
		?int $statusId,
		?int $partnerId,
		?string $firstLetter,
		?string $city,
		?int $userId,
		int &$pageCount,
		int &$totalCount,
	): array
	{
		return $this->findRowsByType(
			FamilyType::PROJECT,
			$page,
			$itemsPerPage,
			$countryId,
			$statusId,
			$partnerId,
			$firstLetter,
			$city,
			$userId,
			$pageCount,
			$totalCount,
		);
	}

	/**
	 * @return list<array{id:int,clientNumber:string,name:string,surname:string,countryId:int,countryImage:string,personEmail:string,partnerId:int,partnerName:string,userId:int,userAcronym:string,userColor:string,statusId:int,statusLabel:string,statusColor:string}>
	 */
	private function findRowsByType(
		FamilyType $type,
		int $page,
		int $itemsPerPage,
		?int $countryId,
		?int $statusId,
		?int $partnerId,
		?string $firstLetter,
		?string $city,
		?int $userId,
		int &$pageCount,
		int &$totalCount,
	): array
	{
		$f = FamilyTableMap::TABLE_NAME;
		$c = CountryTableMap::TABLE_NAME;
		$p = PartnerTableMap::TABLE_NAME;
		$u = UserTableMap::TABLE_NAME;
		$sf = StatusFamilyTableMap::TABLE_NAME;

		$where = [
			"$f." . FamilyTableMap::COL_TYPE . ' = ?',
			"$f." . FamilyTableMap::COL_DELETED . ' = ?',
		];
		$params = [$type->value, 0];

		if ($countryId !== null) {
			$where[] = "$f." . FamilyTableMap::COL_STATE . ' = ?';
			$params[] = $countryId;
		}

		if ($statusId !== null) {
			$where[] = "$f." . FamilyTableMap::COL_STATUS . ' = ?';
			$params[] = $statusId;
		}

		if ($partnerId !== null) {
			$where[] = "$f." . FamilyTableMap::COL_PARTNER_ID . ' = ?';
			$params[] = $partnerId;
		}

		if ($firstLetter !== null && $firstLetter !== '') {
			$where[] = "$f." . FamilyTableMap::COL_SURNAME . ' LIKE ?';
			$params[] = $firstLetter . '%';
		}

		if ($city !== null && $city !== '') {
			$where[] = "$f." . FamilyTableMap::COL_CITY . ' = ?';
			$params[] = $city;
		}

		if ($userId !== null) {
			$where[] = "$f." . FamilyTableMap::COL_USER_ID . ' = ?';
			$params[] = $userId;
		}

		$whereSql = implode(' AND ', $where);
		$totalCount = (int) $this->database->query(
			"SELECT COUNT(*) FROM $f WHERE $whereSql",
			...$params,
		)->fetchField();
		$pageCount = max(1, (int) ceil($totalCount / max(1, $itemsPerPage)));
		$page = min(max(1, $page), $pageCount);
		$offset = ($page - 1) * max(1, $itemsPerPage);

		$sql = "
			SELECT
				$f." . FamilyTableMap::COL_ID . " AS id,
				$f." . FamilyTableMap::COL_CLIENT_NUMBER . " AS client_number,
				$f." . FamilyTableMap::COL_NAME . " AS name,
				$f." . FamilyTableMap::COL_SURNAME . " AS surname,
				$f." . FamilyTableMap::COL_STATE . " AS country_id,
				$c." . CountryTableMap::COL_IMAGE . " AS country_image,
				$f." . FamilyTableMap::COL_PERSON_EMAIL . " AS person_email,
				$f." . FamilyTableMap::COL_PARTNER_ID . " AS partner_id,
				$p." . PartnerTableMap::COL_NAME . " AS partner_name,
				$f." . FamilyTableMap::COL_USER_ID . " AS user_id,
				$u." . UserTableMap::COL_ACRONYM . " AS user_acronym,
				$u." . UserTableMap::COL_COLOR . " AS user_color,
				$f." . FamilyTableMap::COL_STATUS . " AS status_id,
				$sf." . StatusFamilyTableMap::COL_STATUS . " AS status_label,
				$sf." . StatusFamilyTableMap::COL_COLOR . " AS status_color
			FROM $f
			LEFT JOIN $c ON $c." . CountryTableMap::COL_ID . " = $f." . FamilyTableMap::COL_STATE . "
			LEFT JOIN $p ON $p." . PartnerTableMap::COL_ID . " = $f." . FamilyTableMap::COL_PARTNER_ID . "
			LEFT JOIN $u ON $u." . UserTableMap::COL_ID . " = $f." . FamilyTableMap::COL_USER_ID . "
			LEFT JOIN $sf ON $sf." . StatusFamilyTableMap::COL_ID . " = $f." . FamilyTableMap::COL_STATUS . "
			WHERE $whereSql
			ORDER BY $f." . FamilyTableMap::COL_ID . " DESC
			LIMIT ? OFFSET ?
		";
		$queryParams = [...$params, max(1, $itemsPerPage), $offset];
		$rows = $this->database->query($sql, ...$queryParams)->fetchAll();

		return array_map(
			static fn ($row): array => [
				'id' => (int) $row->id,
				'clientNumber' => (string) ($row->client_number ?? ''),
				'name' => (string) ($row->name ?? ''),
				'surname' => (string) ($row->surname ?? ''),
				'countryId' => (int) ($row->country_id ?? 0),
				'countryImage' => (string) ($row->country_image ?? ''),
				'personEmail' => (string) ($row->person_email ?? ''),
				'partnerId' => (int) ($row->partner_id ?? 0),
				'partnerName' => (string) ($row->partner_name ?? ''),
				'userId' => (int) ($row->user_id ?? 0),
				'userAcronym' => (string) ($row->user_acronym ?? ''),
				'userColor' => (string) ($row->user_color ?? ''),
				'statusId' => (int) ($row->status_id ?? 0),
				'statusLabel' => (string) ($row->status_label ?? ''),
				'statusColor' => (string) ($row->status_color ?? ''),
			],
			$rows,
		);
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function findTurnusRowsForFamily(int $familyId): array
	{
		$t = TurnusTableMap::TABLE_NAME;
		$st = StatusTurnusTableMap::TABLE_NAME;

		$sql = "
			SELECT
				$t." . TurnusTableMap::COL_ID . " AS id,
				$t." . TurnusTableMap::COL_DATE_FROM . " AS date_from,
				$t." . TurnusTableMap::COL_DATE_TO . " AS date_to,
				$t." . TurnusTableMap::COL_STATUS . " AS status_id,
				$t." . TurnusTableMap::COL_INVOICE_STATUS . " AS invoice_status_id,
				$t." . TurnusTableMap::COL_FAMILY_ID . " AS family_id,
				$t." . TurnusTableMap::COL_BABYSITTER_ID . " AS babysitter_id,
				$st." . StatusTurnusTableMap::COL_STATUS . " AS status,
				$st." . StatusTurnusTableMap::COL_COLOR . " AS status_color,
				" . FamilyTableMap::TABLE_NAME . "." . FamilyTableMap::COL_NAME . " AS family_name,
				" . FamilyTableMap::TABLE_NAME . "." . FamilyTableMap::COL_SURNAME . " AS family_surname,
				" . FamilyTableMap::TABLE_NAME . "." . FamilyTableMap::COL_DE_PROJECT_NUMBER . " AS family_project_number,
				" . FamilyTableMap::TABLE_NAME . "." . FamilyTableMap::COL_STATE . " AS family_state,
				" . OpatrovatelkaTableMap::TABLE_NAME . "." . OpatrovatelkaTableMap::COL_NAME . " AS babysitter_name,
				" . OpatrovatelkaTableMap::TABLE_NAME . "." . OpatrovatelkaTableMap::COL_SURNAME . " AS babysitter_surname,
				" . SelectWorkPositionTableMap::TABLE_NAME . "." . SelectWorkPositionTableMap::COL_POSITION . " AS work_position
			FROM $t
			LEFT JOIN $st ON $st." . StatusTurnusTableMap::COL_ID . " = $t." . TurnusTableMap::COL_STATUS . "
			LEFT JOIN " . FamilyTableMap::TABLE_NAME . " ON " . FamilyTableMap::TABLE_NAME . "." . FamilyTableMap::COL_ID . " = $t." . TurnusTableMap::COL_FAMILY_ID . "
			LEFT JOIN " . OpatrovatelkaTableMap::TABLE_NAME . " ON " . OpatrovatelkaTableMap::TABLE_NAME . "." . OpatrovatelkaTableMap::COL_ID . " = $t." . TurnusTableMap::COL_BABYSITTER_ID . "
			LEFT JOIN " . SelectWorkPositionTableMap::TABLE_NAME . " ON " . SelectWorkPositionTableMap::TABLE_NAME . "." . SelectWorkPositionTableMap::COL_ID . " = $t." . TurnusTableMap::COL_WORK_POSITION_ID . "
			WHERE $t." . TurnusTableMap::COL_FAMILY_ID . " = ?
				AND $t." . TurnusTableMap::COL_DELETED . " = 0
			ORDER BY
				CASE WHEN $t." . TurnusTableMap::COL_DATE_FROM . " IS NULL OR $t." . TurnusTableMap::COL_DATE_FROM . " = '' OR $t." . TurnusTableMap::COL_DATE_FROM . " = '0000-00-00' THEN 0 ELSE 1 END ASC,
				$t." . TurnusTableMap::COL_DATE_FROM . " DESC,
				$t." . TurnusTableMap::COL_ID . " DESC
		";

		return array_map(
			fn (Row $row): array => [
				'id' => (int) $row->id,
				'familyId' => (int) ($row->family_id ?? 0),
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
			],
			$this->database->query($sql, $familyId)->fetchAll(),
		);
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
