<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\Repository\ChangeLogRepository;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use Nette\Database\Table\ActiveRow;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class ChangeLogRepositoryTest extends DatabaseTestCase
{
	public function testLogChangeStoresEveryColumn(): void
	{
		$repository = $this->getContainer()->getByType(ChangeLogRepository::class);
		$change = [
			'context' => 'babysitter.main',
			'entityTable' => OpatrovatelkaTableMap::TABLE_NAME,
			'entityId' => 12,
			'fieldName' => 'status',
			'fieldLabel' => 'Stav',
			'columnName' => 'status',
			'valueType' => 'select',
			'oldValueId' => '1',
			'oldValueLabel' => 'Aktívna',
			'newValueId' => '2',
			'newValueLabel' => 'Výpoveď',
			'userId' => 5,
			'metadata' => ['action' => 'updated', 'note' => 'ľúbí/á'],
		];
		$repository->logChange($change);
		$repository->logChange(['columnName' => null, 'oldValueId' => null, 'oldValueLabel' => null, 'userId' => null, 'metadata' => null] + $change);

		$rows = array_map(
			static fn (ActiveRow $row): array => array_diff_key($row->toArray(), [
				ChangeLogTableMap::COL_ID => true,
				ChangeLogTableMap::COL_CREATED_AT => true,
			]),
			array_values($this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->order(ChangeLogTableMap::COL_ID)->fetchAll()),
		);

		$expected = [
			ChangeLogTableMap::COL_CONTEXT => 'babysitter.main',
			ChangeLogTableMap::COL_ENTITY_TABLE => OpatrovatelkaTableMap::TABLE_NAME,
			ChangeLogTableMap::COL_ENTITY_ID => 12,
			ChangeLogTableMap::COL_FIELD_NAME => 'status',
			ChangeLogTableMap::COL_FIELD_LABEL => 'Stav',
			ChangeLogTableMap::COL_COLUMN_NAME => 'status',
			ChangeLogTableMap::COL_VALUE_TYPE => 'select',
			ChangeLogTableMap::COL_OLD_VALUE_ID => '1',
			ChangeLogTableMap::COL_OLD_VALUE_LABEL => 'Aktívna',
			ChangeLogTableMap::COL_NEW_VALUE_ID => '2',
			ChangeLogTableMap::COL_NEW_VALUE_LABEL => 'Výpoveď',
			ChangeLogTableMap::COL_USER_ID => 5,
			ChangeLogTableMap::COL_METADATA => '{"action":"updated","note":"ľúbí/á"}',
		];
		self::assertEquals([
			$expected,
			[
				ChangeLogTableMap::COL_COLUMN_NAME => null,
				ChangeLogTableMap::COL_OLD_VALUE_ID => null,
				ChangeLogTableMap::COL_OLD_VALUE_LABEL => null,
				ChangeLogTableMap::COL_USER_ID => null,
				ChangeLogTableMap::COL_METADATA => null,
			] + $expected,
		], $rows);
	}
}
