<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\DTO\Babysitter\BabysitterVideoRow;
use App\Model\DTO\Babysitter\VideoFile;
use App\Model\Query\SqlConditions;
use App\Model\Table\BabysitterVideoTableMap;
use App\Model\Table\UserTableMap;
use Nette\Database\Row;
use Nette\Database\Table\ActiveRow;

class BabysitterVideoRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return BabysitterVideoTableMap::TABLE_NAME;
	}

	/**
	 * Videos of the babysitter, the newest first.
	 *
	 * @return list<BabysitterVideoRow>
	 */
	public function findForBabysitter(int $babysitterId): array
	{
		return $this->fetchVideos($this->createOwnerConditions($babysitterId));
	}

	/**
	 * The video is looked for only among those of the babysitter; an ID of another one finds nothing.
	 */
	public function findForBabysitterById(int $babysitterId, int $id): ?BabysitterVideoRow
	{
		$where = $this->createOwnerConditions($babysitterId)->add('v.' . BabysitterVideoTableMap::COL_ID . ' = ?', $id);

		return $this->fetchVideos($where)[0] ?? null;
	}

	public function insertVideo(int $babysitterId, VideoFile $file, int $uploadedByUserId): int
	{
		$row = $this->insert([
			BabysitterVideoTableMap::COL_BABYSITTER_ID => $babysitterId,
			BabysitterVideoTableMap::COL_ORIGINAL_NAME => $file->originalName,
			BabysitterVideoTableMap::COL_STORED_NAME => $file->storedName,
			BabysitterVideoTableMap::COL_EXTENSION => $file->extension,
			BabysitterVideoTableMap::COL_MIME_TYPE => $file->mimeType,
			BabysitterVideoTableMap::COL_SIZE_BYTES => $file->sizeBytes,
			BabysitterVideoTableMap::COL_DURATION_SECONDS => $file->durationSeconds,
			BabysitterVideoTableMap::COL_CHECKSUM_SHA256 => $file->checksumSha256,
			BabysitterVideoTableMap::COL_UPLOADED_BY_USER_ID => $uploadedByUserId,
			BabysitterVideoTableMap::COL_UPLOADED_AT => date('Y-m-d H:i:s'),
			BabysitterVideoTableMap::COL_ACTIVE => 1,
		]);

		if (!$row instanceof ActiveRow) {
			throw new \RuntimeException('Video sa nepodarilo uložiť.');
		}

		return (int) $row->getPrimary();
	}

	public function softDelete(int $id, int $userId): void
	{
		$this->update($id, [
			BabysitterVideoTableMap::COL_ACTIVE => 0,
			BabysitterVideoTableMap::COL_DELETED_BY_USER_ID => $userId,
			BabysitterVideoTableMap::COL_DELETED_AT => date('Y-m-d H:i:s'),
		]);
	}

	private function createOwnerConditions(int $babysitterId): SqlConditions
	{
		return (new SqlConditions())
			->add('v.' . BabysitterVideoTableMap::COL_BABYSITTER_ID . ' = ?', $babysitterId)
			->add('v.' . BabysitterVideoTableMap::COL_ACTIVE . ' = 1');
	}

	/**
	 * @return list<BabysitterVideoRow>
	 */
	private function fetchVideos(SqlConditions $where): array
	{
		return array_map(
			fn (Row $row): BabysitterVideoRow => new BabysitterVideoRow(
				id: (int) $row->id,
				file: new VideoFile(
					originalName: (string) $row->original_name,
					storedName: (string) $row->stored_name,
					extension: (string) $row->extension,
					mimeType: (string) $row->mime_type,
					sizeBytes: (int) $row->size_bytes,
					durationSeconds: $row->duration_seconds === null ? null : (int) $row->duration_seconds,
					checksumSha256: (string) $row->checksum_sha256,
				),
				uploadedAt: $this->dateService->tryCreateFromDb((string) $row->uploaded_at),
				userName: trim($row->user_name . ' ' . $row->user_second_name),
				userAcronym: (string) $row->user_acronym,
				userColor: (string) $row->user_color,
			),
			$this->database->query(
				'SELECT
					v.' . BabysitterVideoTableMap::COL_ID . ' AS id,
					v.' . BabysitterVideoTableMap::COL_ORIGINAL_NAME . ' AS original_name,
					v.' . BabysitterVideoTableMap::COL_STORED_NAME . ' AS stored_name,
					v.' . BabysitterVideoTableMap::COL_EXTENSION . ' AS extension,
					v.' . BabysitterVideoTableMap::COL_MIME_TYPE . ' AS mime_type,
					v.' . BabysitterVideoTableMap::COL_SIZE_BYTES . ' AS size_bytes,
					v.' . BabysitterVideoTableMap::COL_DURATION_SECONDS . ' AS duration_seconds,
					v.' . BabysitterVideoTableMap::COL_CHECKSUM_SHA256 . ' AS checksum_sha256,
					v.' . BabysitterVideoTableMap::COL_UPLOADED_AT . ' AS uploaded_at,
					u.' . UserTableMap::COL_NAME . ' AS user_name,
					u.' . UserTableMap::COL_SECOND_NAME . ' AS user_second_name,
					u.' . UserTableMap::COL_ACRONYM . ' AS user_acronym,
					u.' . UserTableMap::COL_COLOR . ' AS user_color
				FROM ' . BabysitterVideoTableMap::TABLE_NAME . ' v
				LEFT JOIN ' . UserTableMap::TABLE_NAME . ' u ON u.' . UserTableMap::COL_ID . ' = v.' . BabysitterVideoTableMap::COL_UPLOADED_BY_USER_ID . '
				WHERE ?
				ORDER BY v.' . BabysitterVideoTableMap::COL_UPLOADED_AT . ' DESC, v.' . BabysitterVideoTableMap::COL_ID . ' DESC',
				$where->toLiteral(),
			)->fetchAll(),
		);
	}
}
