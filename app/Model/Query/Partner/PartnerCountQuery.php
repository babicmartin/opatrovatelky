<?php declare(strict_types=1);

namespace App\Model\Query\Partner;

use App\Model\DTO\Stats\PartnerFamilyCount;
use App\Model\Enum\Family\FamilyStatus;
use App\Model\Enum\Family\FamilyType;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\PartnerTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class PartnerCountQuery
{
	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * Every partner with the number of active families, zero included, the newest partner first.
	 * Neither projects nor deleted families count.
	 *
	 * @return list<PartnerFamilyCount>
	 */
	public function countActiveFamilies(): array
	{
		return array_map(
			static fn (Row $row): PartnerFamilyCount => new PartnerFamilyCount(
				(int) $row->id,
				(string) $row->name,
				(int) $row->total,
			),
			$this->database->query(
				'SELECT
					p.' . PartnerTableMap::COL_ID . ' AS id,
					p.' . PartnerTableMap::COL_NAME . ' AS name,
					COUNT(f.' . FamilyTableMap::COL_ID . ') AS total
				FROM ' . PartnerTableMap::TABLE_NAME . ' p
				LEFT JOIN ' . FamilyTableMap::TABLE_NAME . ' f ON f.' . FamilyTableMap::COL_PARTNER_ID . ' = p.' . PartnerTableMap::COL_ID . '
					AND f.' . FamilyTableMap::COL_TYPE . ' = ?
					AND f.' . FamilyTableMap::COL_STATUS . ' = ?
					AND f.' . FamilyTableMap::COL_DELETED . ' = 0
				GROUP BY p.' . PartnerTableMap::COL_ID . ', p.' . PartnerTableMap::COL_NAME . '
				ORDER BY p.' . PartnerTableMap::COL_ID . ' DESC',
				FamilyType::FAMILY->value,
				FamilyStatus::ACTIVE,
			)->fetchAll(),
		);
	}
}
