<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Document\DocumentInput;
use App\Model\DTO\Document\DocumentRow;
use App\Model\Query\SqlConditions;
use App\Model\Table\FileTableMap;
use App\Model\Table\UserTableMap;
use Nette\Database\Row;
use Nette\Database\Table\ActiveRow;

class FileRepository extends BaseRepository
{
	private const string UNKNOWN_TYPE = 'file';

	protected function getTableName(): string
	{
		return FileTableMap::TABLE_NAME;
	}

	/**
	 * Documents of the record, the newest first.
	 *
	 * @return list<DocumentRow>
	 */
	public function findDocuments(string $dir, int $ownerId): array
	{
		return $this->fetchDocuments($this->createOwnerConditions($dir, $ownerId));
	}

	/**
	 * The document is looked for only among those of the record; an ID of another record finds nothing.
	 */
	public function findDocument(string $dir, int $ownerId, int $id): ?DocumentRow
	{
		$where = $this->createOwnerConditions($dir, $ownerId)->add('f.' . FileTableMap::COL_ID . ' = ?', $id);

		return $this->fetchDocuments($where)[0] ?? null;
	}

	/**
	 * @param list<string> $dirs folders the record may have its documents in
	 */
	public function documentExists(array $dirs, int $ownerId, int $id): bool
	{
		return $this->findAll()
			->where(FileTableMap::COL_ID, $id)
			->where(FileTableMap::COL_DIR, array_map(fn (string $dir): string => $this->createPath($dir, $ownerId), $dirs))
			->where(FileTableMap::COL_ACTIVE, 1)
			->count('*') > 0;
	}

	public function insertDocument(string $dir, int $ownerId, string $name, string $type, int $userId): int
	{
		$row = $this->insert([
			FileTableMap::COL_DIR => $this->createPath($dir, $ownerId),
			FileTableMap::COL_NAME => $name,
			FileTableMap::COL_TYPE => $type,
			FileTableMap::COL_USER => $userId,
			FileTableMap::COL_UPLOAD => date('Y-m-d H:i:s'),
			FileTableMap::COL_ACTIVE => 1,
		]);

		if (!$row instanceof ActiveRow) {
			throw new \RuntimeException('Document row was not created.');
		}

		return (int) $row->{FileTableMap::COL_ID};
	}

	public function updateDocument(int $id, DocumentInput $input): void
	{
		$columns = [
			FileTableMap::COL_NOTICE => $input->notice,
			FileTableMap::COL_VALID_FROM => $input->validFrom?->format('Y-m-d'),
			FileTableMap::COL_VALID_TO => $input->validTo?->format('Y-m-d'),
		];
		if ($input->statusId !== null) {
			$columns[FileTableMap::COL_STATUS] = $input->statusId;
		}

		$this->update($id, $columns);
	}

	public function softDelete(int $id): void
	{
		$this->update($id, [
			FileTableMap::COL_ACTIVE => 0,
		]);
	}

	private function createPath(string $dir, int $ownerId): string
	{
		return $dir . '/' . $ownerId;
	}

	private function createOwnerConditions(string $dir, int $ownerId): SqlConditions
	{
		return (new SqlConditions())
			->add('f.' . FileTableMap::COL_DIR . ' = ?', $this->createPath($dir, $ownerId))
			->add('f.' . FileTableMap::COL_ACTIVE . ' = 1');
	}

	/**
	 * @return list<DocumentRow>
	 */
	private function fetchDocuments(SqlConditions $where): array
	{
		return array_map(
			fn (Row $row): DocumentRow => new DocumentRow(
				id: (int) $row->id,
				name: (string) $row->name,
				type: (string) ($row->type ?? self::UNKNOWN_TYPE),
				uploadedAt: $this->dateService->tryCreateFromDb((string) $row->uploaded_at),
				notice: (string) $row->notice,
				validFrom: $this->dateService->tryCreateFromDb((string) $row->valid_from),
				validTo: $this->dateService->tryCreateFromDb((string) $row->valid_to),
				statusId: (int) $row->status_id,
				userAcronym: (string) $row->user_acronym,
				userColor: (string) $row->user_color,
			),
			$this->database->query(
				'SELECT
					f.' . FileTableMap::COL_ID . ' AS id,
					f.' . FileTableMap::COL_NAME . ' AS name,
					f.' . FileTableMap::COL_TYPE . ' AS type,
					f.' . FileTableMap::COL_UPLOAD . ' AS uploaded_at,
					f.' . FileTableMap::COL_NOTICE . ' AS notice,
					f.' . FileTableMap::COL_VALID_FROM . ' AS valid_from,
					f.' . FileTableMap::COL_VALID_TO . ' AS valid_to,
					f.' . FileTableMap::COL_STATUS . ' AS status_id,
					u.' . UserTableMap::COL_ACRONYM . ' AS user_acronym,
					u.' . UserTableMap::COL_COLOR . ' AS user_color
				FROM ' . FileTableMap::TABLE_NAME . ' f
				LEFT JOIN ' . UserTableMap::TABLE_NAME . ' u ON u.' . UserTableMap::COL_ID . ' = f.' . FileTableMap::COL_USER . '
				WHERE ?
				ORDER BY f.' . FileTableMap::COL_ID . ' DESC',
				$where->toLiteral(),
			)->fetchAll(),
		);
	}
}
