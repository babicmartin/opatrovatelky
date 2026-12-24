<?php declare(strict_types=1);

namespace App\Model\Query\Audit;

use App\Model\DTO\Audit\ChangeLogEntity;
use App\Model\DTO\Audit\ChangeLogRow;
use App\Model\Enum\Audit\ChangeLogAction;
use App\Model\Enum\Audit\ChangeLogContext;
use App\Model\Enum\Audit\ChangeLogSection;
use App\Model\Enum\Audit\ChangeLogValueType;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class ChangeLogQuery
{
	use AuditUserTrait;

	private const string SOURCE = '
			FROM ' . ChangeLogTableMap::TABLE_NAME . ' l
			LEFT JOIN ' . UserTableMap::TABLE_NAME . ' u ON u.' . UserTableMap::COL_ID . ' = l.' . ChangeLogTableMap::COL_USER_ID . '
			WHERE ?';

	public function __construct(
		private Explorer $database,
		private DateService $dateService,
		private ChangeLogConditionsFactory $conditionsFactory,
		private ChangeLogEntityQuery $entityQuery,
	) {
	}

	/**
	 * Changes, the newest first. A page past the end shows the last one.
	 *
	 * @return PagedResult<ChangeLogRow>
	 */
	public function find(ChangeLogFilter $filter, PageRequest $page): PagedResult
	{
		$where = $this->conditionsFactory->create($filter)->toLiteral();
		$totalCount = (int) $this->database->query('SELECT COUNT(*)' . self::SOURCE, $where)->fetchField();

		$rows = $this->database->query(
			'SELECT
				l.' . ChangeLogTableMap::COL_ID . ' AS id,
				l.' . ChangeLogTableMap::COL_CREATED_AT . ' AS created_at,
				l.' . ChangeLogTableMap::COL_CONTEXT . ' AS context,
				l.' . ChangeLogTableMap::COL_ENTITY_TABLE . ' AS entity_table,
				l.' . ChangeLogTableMap::COL_ENTITY_ID . ' AS entity_id,
				l.' . ChangeLogTableMap::COL_FIELD_LABEL . ' AS field_label,
				l.' . ChangeLogTableMap::COL_VALUE_TYPE . ' AS value_type,
				l.' . ChangeLogTableMap::COL_OLD_VALUE_ID . ' AS old_value_id,
				l.' . ChangeLogTableMap::COL_OLD_VALUE_LABEL . ' AS old_value_label,
				l.' . ChangeLogTableMap::COL_NEW_VALUE_ID . ' AS new_value_id,
				l.' . ChangeLogTableMap::COL_NEW_VALUE_LABEL . ' AS new_value_label,
				l.' . ChangeLogTableMap::COL_METADATA . ' AS metadata,' . self::USER_COLUMNS . self::SOURCE . '
			ORDER BY l.' . ChangeLogTableMap::COL_ID . ' DESC
			LIMIT ? OFFSET ?',
			$where,
			$page->itemsPerPage,
			$page->getOffset($totalCount),
		)->fetchAll();

		$idsByTable = [];
		foreach ($rows as $row) {
			$idsByTable[(string) $row->entity_table][] = (int) $row->entity_id;
		}
		$entities = $this->entityQuery->find($idsByTable);

		return new PagedResult(
			array_map(fn (Row $row): ChangeLogRow => $this->createRow($row, $entities[$row->entity_table][$row->entity_id]), $rows),
			$totalCount,
		);
	}

	private function createRow(Row $row, ChangeLogEntity $entity): ChangeLogRow
	{
		$context = (string) $row->context;
		$valueType = (string) $row->value_type;

		return new ChangeLogRow(
			id: (int) $row->id,
			createdAt: $this->dateService->tryCreateFromDb((string) $row->created_at),
			userName: $this->readUserName($row),
			sectionLabel: ChangeLogSection::fromContext($context)?->label() ?? $context,
			contextLabel: ChangeLogContext::tryFrom($context)?->label() ?? $context,
			entity: $entity,
			fieldLabel: (string) $row->field_label,
			valueTypeLabel: ChangeLogValueType::tryFrom($valueType)?->label() ?? $valueType,
			oldValueId: $row->old_value_id,
			oldValueLabel: $row->old_value_label,
			newValueId: $row->new_value_id,
			newValueLabel: $row->new_value_label,
			action: ChangeLogAction::resolve(
				$this->readRecordedAction((string) $row->metadata),
				hasOldValue: $row->old_value_id . $row->old_value_label !== '',
				hasNewValue: $row->new_value_id . $row->new_value_label !== '',
			),
		);
	}

	private function readRecordedAction(string $metadata): ?string
	{
		$decoded = json_decode($metadata, true);
		$action = is_array($decoded) ? $decoded['action'] ?? null : null;

		return is_scalar($action) ? (string) $action : null;
	}
}
