<?php declare(strict_types=1);

namespace App\Model\Query\Family;

use App\Model\DTO\Family\FamilyLastRow;
use App\Model\Enum\Family\FamilyType;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\StatusFamilyTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class FamilyListQuery
{
	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * The newest families or projects, deleted ones are left out.
	 *
	 * @return list<FamilyLastRow>
	 */
	public function findLast(FamilyType $type, int $limit): array
	{
		return array_map(
			static fn (Row $row): FamilyLastRow => new FamilyLastRow(
				id: (int) $row->id,
				name: (string) $row->name,
				surname: (string) $row->surname,
				statusId: (int) $row->status_id,
				statusLabel: (string) $row->status_label,
				statusColor: (string) $row->status_color,
			),
			$this->database->query(
				'SELECT
					f.' . FamilyTableMap::COL_ID . ' AS id,
					f.' . FamilyTableMap::COL_NAME . ' AS name,
					f.' . FamilyTableMap::COL_SURNAME . ' AS surname,
					f.' . FamilyTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusFamilyTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusFamilyTableMap::COL_COLOR . ' AS status_color
				FROM ' . FamilyTableMap::TABLE_NAME . ' f
				LEFT JOIN ' . StatusFamilyTableMap::TABLE_NAME . ' s ON s.' . StatusFamilyTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATUS . '
				WHERE f.' . FamilyTableMap::COL_TYPE . ' = ?
					AND f.' . FamilyTableMap::COL_DELETED . ' = 0
				ORDER BY f.' . FamilyTableMap::COL_ID . ' DESC
				LIMIT ?',
				$type->value,
				$limit,
			)->fetchAll(),
		);
	}
}
