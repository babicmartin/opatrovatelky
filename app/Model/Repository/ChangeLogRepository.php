<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Table\ChangeLogTableMap;

class ChangeLogRepository extends BaseRepository
{
	protected function getTableName(): string
	{
		return ChangeLogTableMap::TABLE_NAME;
	}

	/**
	 * @param array{
	 *     context:string,
	 *     entityTable:string,
	 *     entityId:int,
	 *     fieldName:string,
	 *     fieldLabel:string,
	 *     columnName:?string,
	 *     valueType:string,
	 *     oldValueId:?string,
	 *     oldValueLabel:?string,
	 *     newValueId:?string,
	 *     newValueLabel:?string,
	 *     userId:?int,
	 *     metadata:?array<string, mixed>
	 * } $change
	 */
	public function logChange(array $change): void
	{
		$metadata = $change['metadata'] !== null ? json_encode($change['metadata'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
		if ($metadata === false) {
			$metadata = null;
		}

		$this->insert([
			ChangeLogTableMap::COL_CONTEXT => $change['context'],
			ChangeLogTableMap::COL_ENTITY_TABLE => $change['entityTable'],
			ChangeLogTableMap::COL_ENTITY_ID => $change['entityId'],
			ChangeLogTableMap::COL_FIELD_NAME => $change['fieldName'],
			ChangeLogTableMap::COL_FIELD_LABEL => $change['fieldLabel'],
			ChangeLogTableMap::COL_COLUMN_NAME => $change['columnName'],
			ChangeLogTableMap::COL_VALUE_TYPE => $change['valueType'],
			ChangeLogTableMap::COL_OLD_VALUE_ID => $change['oldValueId'],
			ChangeLogTableMap::COL_OLD_VALUE_LABEL => $change['oldValueLabel'],
			ChangeLogTableMap::COL_NEW_VALUE_ID => $change['newValueId'],
			ChangeLogTableMap::COL_NEW_VALUE_LABEL => $change['newValueLabel'],
			ChangeLogTableMap::COL_USER_ID => $change['userId'],
			ChangeLogTableMap::COL_METADATA => $metadata,
		]);
	}
}
