<?php declare(strict_types=1);

namespace App\Model\Query\Family;

use App\Model\DTO\Stats\CountryCount;
use App\Model\DTO\Stats\ManagerCount;
use App\Model\DTO\Stats\StatusCount;
use App\Model\Enum\Family\FamilyStatus;
use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Query\SqlConditions;
use App\Model\Query\Stats\LookupCountQuery;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\UserTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class FamilyCountQuery
{
	public function __construct(
		private Explorer $database,
		private LookupCountQuery $lookupCountQuery,
	) {
	}

	/**
	 * Statuses that at least one family has, deleted families do not count.
	 *
	 * @return list<StatusCount>
	 */
	public function countByStatus(FamilyType $type): array
	{
		return $this->lookupCountQuery->countByStatus(
			StatusFamilyTableMap::TABLE_NAME,
			FamilyTableMap::TABLE_NAME,
			FamilyTableMap::COL_STATUS,
			$this->createConditions($type),
		);
	}

	/**
	 * Countries that at least one family has, deleted families do not count.
	 *
	 * @return list<CountryCount>
	 */
	public function countByCountry(FamilyType $type): array
	{
		return $this->lookupCountQuery->countByCountry(
			FamilyTableMap::TABLE_NAME,
			FamilyTableMap::COL_STATE,
			$this->createConditions($type),
		);
	}

	/**
	 * Every user below the administrator with the number of active families, zero included.
	 * Deleted families do not count.
	 *
	 * @return list<ManagerCount>
	 */
	public function countByManager(FamilyType $type): array
	{
		return array_map(
			static fn (Row $row): ManagerCount => new ManagerCount(
				(int) $row->id,
				(string) $row->name,
				(string) $row->second_name,
				(int) $row->total,
			),
			$this->database->query(
				'SELECT
					u.' . UserTableMap::COL_ID . ' AS id,
					u.' . UserTableMap::COL_NAME . ' AS name,
					u.' . UserTableMap::COL_SECOND_NAME . ' AS second_name,
					COUNT(f.' . FamilyTableMap::COL_ID . ') AS total
				FROM ' . UserTableMap::TABLE_NAME . ' u
				LEFT JOIN ' . FamilyTableMap::TABLE_NAME . ' f ON f.' . FamilyTableMap::COL_USER_ID . ' = u.' . UserTableMap::COL_ID . '
					AND f.' . FamilyTableMap::COL_TYPE . ' = ?
					AND f.' . FamilyTableMap::COL_STATUS . ' = ?
					AND f.' . FamilyTableMap::COL_DELETED . ' = 0
				WHERE u.' . UserTableMap::COL_PERMISSION . ' < ?
				GROUP BY u.' . UserTableMap::COL_ID . ', u.' . UserTableMap::COL_NAME . ', u.' . UserTableMap::COL_SECOND_NAME . '
				ORDER BY u.' . UserTableMap::COL_NAME . ' ASC, u.' . UserTableMap::COL_ID . ' ASC',
				$type->value,
				FamilyStatus::ACTIVE,
				UserRole::ADMIN->getPermissionId(),
			)->fetchAll(),
		);
	}

	private function createConditions(FamilyType $type): SqlConditions
	{
		return (new SqlConditions())
			->add('t.' . FamilyTableMap::COL_TYPE . ' = ?', $type->value)
			->add('t.' . FamilyTableMap::COL_DELETED . ' = 0');
	}
}
