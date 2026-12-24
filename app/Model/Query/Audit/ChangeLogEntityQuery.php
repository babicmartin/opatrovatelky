<?php declare(strict_types=1);

namespace App\Model\Query\Audit;

use App\Model\DTO\Audit\ChangeLogEntity;
use App\Model\Enum\Audit\ChangeLogEntityType;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\FileTableMap;
use App\Model\Table\MissingRegistryTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\TranslateTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;

/**
 * Names the records written in the change log. Every table is read at most once, no matter how many records are asked for:
 * first the documents, then what names other records (turnus, proposal, task, absence), then the people and the companies.
 */
final readonly class ChangeLogEntityQuery
{
	public function __construct(
		private Explorer $database,
		private DateService $dateService,
	) {
	}

	/**
	 * @param array<string, list<int>> $idsByTable tables and IDs as the log stores them
	 * @return array<string, array<int, ChangeLogEntity>> table => ID => record; none of the asked ones is left out
	 */
	public function find(array $idsByTable): array
	{
		$ids = [];
		foreach ($idsByTable as $table => $tableIds) {
			$type = ChangeLogEntityType::fromTable($table);
			if ($type !== null) {
				$ids[$type->value] = [...$ids[$type->value] ?? [], ...$tableIds];
			}
		}

		$entities = $this->findEntities($ids);

		$result = [];
		foreach ($idsByTable as $table => $tableIds) {
			$type = ChangeLogEntityType::fromTable($table);
			$found = $type !== null ? $entities[$type->value] : [];
			foreach ($tableIds as $id) {
				$result[$table][$id] = $found[$id] ?? new ChangeLogEntity($type, $id, '#' . $id);
			}
		}

		return $result;
	}

	/**
	 * @param array<string, list<int>> $ids type => IDs
	 * @return array<string, array<int, ChangeLogEntity>> type => ID => record
	 */
	private function findEntities(array $ids): array
	{
		$documents = $this->findRows(FileTableMap::TABLE_NAME, $ids[ChangeLogEntityType::DOCUMENT->value] ?? [], [
			FileTableMap::COL_DIR,
			FileTableMap::COL_NAME,
		]);
		foreach ($documents as $document) {
			$owner = $this->readDocumentOwner($document);
			if ($owner !== null) {
				[$ownerType, $ownerId] = $owner;
				$ids[$ownerType->value][] = $ownerId;
			}
		}

		$turnuses = $this->findRows(TurnusTableMap::TABLE_NAME, $ids[ChangeLogEntityType::TURNUS->value] ?? [], [
			TurnusTableMap::COL_FAMILY_ID,
			TurnusTableMap::COL_BABYSITTER_ID,
			TurnusTableMap::COL_DATE_FROM,
			TurnusTableMap::COL_DATE_TO,
			TurnusTableMap::COL_DELETED,
		]);
		$proposals = $this->findRows(FamilyProposalTableMap::TABLE_NAME, $ids[ChangeLogEntityType::PROPOSAL->value] ?? [], [
			FamilyProposalTableMap::COL_FAMILY_ID,
			FamilyProposalTableMap::COL_BABYSITTER_ID,
			FamilyProposalTableMap::COL_DELETED,
		]);
		$todos = $this->findRows(TodoClientTableMap::TABLE_NAME, $ids[ChangeLogEntityType::TODO->value] ?? [], [
			TodoClientTableMap::COL_FAMILY_ID,
			TodoClientTableMap::COL_BABYSITTER_ID,
			TodoClientTableMap::COL_TITLE,
		]);
		$absences = $this->findRows(MissingRegistryTableMap::TABLE_NAME, $ids[ChangeLogEntityType::MISSING_REGISTRY->value] ?? [], [
			MissingRegistryTableMap::COL_USER_ID,
			MissingRegistryTableMap::COL_DATE_FROM,
			MissingRegistryTableMap::COL_DATE_TO,
		]);

		$families = $this->findFamilies([
			...$ids[ChangeLogEntityType::FAMILY->value] ?? [],
			...$this->readIds($turnuses, TurnusTableMap::COL_FAMILY_ID),
			...$this->readIds($proposals, FamilyProposalTableMap::COL_FAMILY_ID),
			...$this->readIds($todos, TodoClientTableMap::COL_FAMILY_ID),
		]);
		$babysitters = $this->findBabysitters([
			...$ids[ChangeLogEntityType::BABYSITTER->value] ?? [],
			...$this->readIds($turnuses, TurnusTableMap::COL_BABYSITTER_ID),
			...$this->readIds($proposals, FamilyProposalTableMap::COL_BABYSITTER_ID),
			...$this->readIds($todos, TodoClientTableMap::COL_BABYSITTER_ID),
		]);
		$users = $this->findUsers([
			...$ids[ChangeLogEntityType::USER->value] ?? [],
			...$this->readIds($absences, MissingRegistryTableMap::COL_USER_ID),
		]);

		$entities = [
			ChangeLogEntityType::FAMILY->value => $families,
			ChangeLogEntityType::BABYSITTER->value => $babysitters,
			ChangeLogEntityType::USER->value => $users,
			ChangeLogEntityType::TURNUS->value => array_map(
				fn (ActiveRow $row): ChangeLogEntity => $this->createTurnus($row, $families, $babysitters),
				$turnuses,
			),
			ChangeLogEntityType::PROPOSAL->value => array_map(
				fn (ActiveRow $row): ChangeLogEntity => $this->createProposal($row, $families, $babysitters),
				$proposals,
			),
			ChangeLogEntityType::TODO->value => array_map(
				fn (ActiveRow $row): ChangeLogEntity => $this->createTodo($row, $families, $babysitters),
				$todos,
			),
			ChangeLogEntityType::MISSING_REGISTRY->value => array_map(
				fn (ActiveRow $row): ChangeLogEntity => $this->createAbsence($row, $users),
				$absences,
			),
			ChangeLogEntityType::PARTNER->value => $this->findNamed(ChangeLogEntityType::PARTNER, PartnerTableMap::TABLE_NAME, PartnerTableMap::COL_NAME, $ids),
			ChangeLogEntityType::AGENCY->value => $this->findNamed(ChangeLogEntityType::AGENCY, AgencyTableMap::TABLE_NAME, AgencyTableMap::COL_NAME, $ids),
			ChangeLogEntityType::COUNTRY->value => $this->findNamed(ChangeLogEntityType::COUNTRY, CountryTableMap::TABLE_NAME, CountryTableMap::COL_NAME, $ids),
			ChangeLogEntityType::TRANSLATION->value => array_map(
				static fn (ActiveRow $row): ChangeLogEntity => new ChangeLogEntity(ChangeLogEntityType::TRANSLATION, (int) $row->id, 'Preklad #' . $row->id),
				$this->findRows(TranslateTableMap::TABLE_NAME, $ids[ChangeLogEntityType::TRANSLATION->value] ?? [], []),
			),
		];
		$entities[ChangeLogEntityType::DOCUMENT->value] = array_map(
			fn (ActiveRow $row): ChangeLogEntity => $this->createDocument($row, $entities),
			$documents,
		);

		return $entities;
	}

	/**
	 * @param list<int> $ids
	 * @return array<int, ChangeLogEntity>
	 */
	private function findFamilies(array $ids): array
	{
		return array_map(
			fn (ActiveRow $row): ChangeLogEntity => new ChangeLogEntity(
				ChangeLogEntityType::FAMILY,
				(int) $row->id,
				$this->formatPerson($row->{FamilyTableMap::COL_SURNAME}, $row->{FamilyTableMap::COL_NAME}, $row->{FamilyTableMap::COL_CLIENT_NUMBER})
					?: 'Rodina/projekt #' . $row->id,
				isOpenable: (int) $row->{FamilyTableMap::COL_DELETED} === 0,
			),
			$this->findRows(FamilyTableMap::TABLE_NAME, $ids, [
				FamilyTableMap::COL_SURNAME,
				FamilyTableMap::COL_NAME,
				FamilyTableMap::COL_CLIENT_NUMBER,
				FamilyTableMap::COL_DELETED,
			]),
		);
	}

	/**
	 * @param list<int> $ids
	 * @return array<int, ChangeLogEntity>
	 */
	private function findBabysitters(array $ids): array
	{
		return array_map(
			fn (ActiveRow $row): ChangeLogEntity => new ChangeLogEntity(
				ChangeLogEntityType::BABYSITTER,
				(int) $row->id,
				$this->formatPerson($row->{OpatrovatelkaTableMap::COL_SURNAME}, $row->{OpatrovatelkaTableMap::COL_NAME}, $row->{OpatrovatelkaTableMap::COL_CLIENT_NUMBER})
					?: 'Profil #' . $row->id,
				isOpenable: (int) $row->{OpatrovatelkaTableMap::COL_ACTIVE} === 1,
			),
			$this->findRows(OpatrovatelkaTableMap::TABLE_NAME, $ids, [
				OpatrovatelkaTableMap::COL_SURNAME,
				OpatrovatelkaTableMap::COL_NAME,
				OpatrovatelkaTableMap::COL_CLIENT_NUMBER,
				OpatrovatelkaTableMap::COL_ACTIVE,
			]),
		);
	}

	/**
	 * @param list<int> $ids
	 * @return array<int, ChangeLogEntity>
	 */
	private function findUsers(array $ids): array
	{
		return array_map(
			fn (ActiveRow $row): ChangeLogEntity => new ChangeLogEntity(
				ChangeLogEntityType::USER,
				(int) $row->id,
				$this->formatPerson($row->{UserTableMap::COL_SECOND_NAME}, $row->{UserTableMap::COL_NAME}) ?: 'Používateľ #' . $row->id,
				isOpenable: true,
			),
			$this->findRows(UserTableMap::TABLE_NAME, $ids, [UserTableMap::COL_SECOND_NAME, UserTableMap::COL_NAME]),
		);
	}

	/**
	 * Records called by one column.
	 *
	 * @param array<string, list<int>> $ids type => IDs
	 * @return array<int, ChangeLogEntity>
	 */
	private function findNamed(ChangeLogEntityType $type, string $table, string $nameColumn, array $ids): array
	{
		return array_map(
			static fn (ActiveRow $row): ChangeLogEntity => new ChangeLogEntity(
				$type,
				(int) $row->id,
				trim((string) $row->{$nameColumn}) ?: '#' . $row->id,
				isOpenable: true,
			),
			$this->findRows($table, $ids[$type->value] ?? [], [$nameColumn]),
		);
	}

	/**
	 * @param array<int, ChangeLogEntity> $families
	 * @param array<int, ChangeLogEntity> $babysitters
	 */
	private function createTurnus(ActiveRow $row, array $families, array $babysitters): ChangeLogEntity
	{
		return new ChangeLogEntity(
			ChangeLogEntityType::TURNUS,
			(int) $row->id,
			'Turnus #' . $row->id . ': '
				. $this->readLabel($families, $row->{TurnusTableMap::COL_FAMILY_ID}, 'Rodina neuvedená') . ' / '
				. $this->readLabel($babysitters, $row->{TurnusTableMap::COL_BABYSITTER_ID}, 'Opatrovateľka neuvedená')
				. $this->formatPeriod($row->{TurnusTableMap::COL_DATE_FROM}, $row->{TurnusTableMap::COL_DATE_TO}),
			isOpenable: (int) $row->{TurnusTableMap::COL_DELETED} === 0,
		);
	}

	/**
	 * @param array<int, ChangeLogEntity> $families
	 * @param array<int, ChangeLogEntity> $babysitters
	 */
	private function createProposal(ActiveRow $row, array $families, array $babysitters): ChangeLogEntity
	{
		return new ChangeLogEntity(
			ChangeLogEntityType::PROPOSAL,
			(int) $row->id,
			'Návrh #' . $row->id . ': '
				. $this->readLabel($families, $row->{FamilyProposalTableMap::COL_FAMILY_ID}, 'Rodina neuvedená') . ' / '
				. $this->readLabel($babysitters, $row->{FamilyProposalTableMap::COL_BABYSITTER_ID}, 'Opatrovateľka neuvedená'),
			isOpenable: (int) $row->{FamilyProposalTableMap::COL_DELETED} === 0,
		);
	}

	/**
	 * @param array<int, ChangeLogEntity> $families
	 * @param array<int, ChangeLogEntity> $babysitters
	 */
	private function createTodo(ActiveRow $row, array $families, array $babysitters): ChangeLogEntity
	{
		$people = array_filter([
			$this->readLabel($families, $row->{TodoClientTableMap::COL_FAMILY_ID}, ''),
			$this->readLabel($babysitters, $row->{TodoClientTableMap::COL_BABYSITTER_ID}, ''),
		], static fn (string $label): bool => $label !== '');
		$title = trim((string) $row->{TodoClientTableMap::COL_TITLE}) ?: 'Úloha #' . $row->id;

		return new ChangeLogEntity(
			ChangeLogEntityType::TODO,
			(int) $row->id,
			$people === [] ? $title : $title . ': ' . implode(' / ', $people),
			isOpenable: true,
		);
	}

	/**
	 * @param array<int, ChangeLogEntity> $users
	 */
	private function createAbsence(ActiveRow $row, array $users): ChangeLogEntity
	{
		return new ChangeLogEntity(
			ChangeLogEntityType::MISSING_REGISTRY,
			(int) $row->id,
			'Neprítomnosť #' . $row->id . ': '
				. $this->readLabel($users, $row->{MissingRegistryTableMap::COL_USER_ID}, 'Používateľ neuvedený')
				. $this->formatPeriod($row->{MissingRegistryTableMap::COL_DATE_FROM}, $row->{MissingRegistryTableMap::COL_DATE_TO}),
		);
	}

	/**
	 * @param array<string, array<int, ChangeLogEntity>> $entities type => ID => record
	 */
	private function createDocument(ActiveRow $row, array $entities): ChangeLogEntity
	{
		$fileName = trim((string) $row->{FileTableMap::COL_NAME});
		$owner = $this->readDocumentOwner($row);
		if ($owner === null) {
			return new ChangeLogEntity(ChangeLogEntityType::DOCUMENT, (int) $row->id, $fileName ?: '#' . $row->id, fileName: $fileName);
		}

		[$type, $ownerId] = $owner;
		$entity = $entities[$type->value][$ownerId] ?? new ChangeLogEntity($type, $ownerId, '#' . $ownerId);

		return new ChangeLogEntity($type, $ownerId, $entity->label, $entity->isOpenable, $fileName);
	}

	/**
	 * Owner by the directory of the document, `babysitters/12`.
	 *
	 * @return ?array{ChangeLogEntityType, int}
	 */
	private function readDocumentOwner(ActiveRow $document): ?array
	{
		if (!preg_match('~^([a-z-]+)/([0-9]+)$~D', trim((string) $document->{FileTableMap::COL_DIR}), $match)) {
			return null;
		}

		$type = ChangeLogEntityType::fromDocumentDirectory($match[1]);
		$id = (int) $match[2];

		return $type !== null && $id > 0 ? [$type, $id] : null;
	}

	/**
	 * @param list<int> $ids
	 * @param list<string> $columns
	 * @return array<int, ActiveRow> ID => row
	 */
	private function findRows(string $table, array $ids, array $columns): array
	{
		$ids = array_filter(array_unique($ids), static fn (int $id): bool => $id > 0);

		return $ids === [] ? [] : $this->database->table($table)
			->select(implode(', ', ['id', ...$columns]))
			->where('id', $ids)
			->fetchAll();
	}

	/**
	 * @param array<int, ActiveRow> $rows
	 * @return list<int>
	 */
	private function readIds(array $rows, string $column): array
	{
		return array_values(array_map(static fn (ActiveRow $row): int => (int) $row->{$column}, $rows));
	}

	/**
	 * @param array<int, ChangeLogEntity> $entities
	 */
	private function readLabel(array $entities, ?int $id, string $empty): string
	{
		return $id === null || $id <= 0 ? $empty : $entities[$id]->label ?? '#' . $id;
	}

	private function formatPerson(?string $surname, ?string $name, ?string $clientNumber = null): string
	{
		$fullName = trim($surname . ' ' . $name);
		$clientNumber = trim((string) $clientNumber);

		return $fullName !== '' && $clientNumber !== '' ? $fullName . ' (' . $clientNumber . ')' : $fullName . $clientNumber;
	}

	private function formatPeriod(mixed $from, mixed $to): string
	{
		$from = $this->dateService->tryCreateFromDb((string) $from)?->format('d.m.Y');
		$to = $this->dateService->tryCreateFromDb((string) $to)?->format('d.m.Y');

		return $from === null && $to === null ? '' : ' (' . ($from ?? '?') . ' - ' . ($to ?? '?') . ')';
	}
}
