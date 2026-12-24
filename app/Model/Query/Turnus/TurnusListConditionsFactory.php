<?php declare(strict_types=1);

namespace App\Model\Query\Turnus;

use App\Model\Enum\Turnus\TurnusStatus;
use App\Model\Query\SqlConditions;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\TurnusTableMap;
use Psr\Clock\ClockInterface;

/**
 * Which turnuses the list shows. The list and the items of its filters ask here, so they never differ.
 * The table `sn_turnus` has the alias `t`.
 */
final readonly class TurnusListConditionsFactory
{
	public function __construct(
		private ClockInterface $clock,
	) {
	}

	public function create(TurnusListFilter $filter): SqlConditions
	{
		$conditions = (new SqlConditions())
			->add('t.' . TurnusTableMap::COL_DELETED . ' = 0')
			->equalIfSet('t.' . TurnusTableMap::COL_AGENCY_ID, $filter->agencyId);
		if ($filter->countryId !== null) {
			$conditions->add(
				't.' . TurnusTableMap::COL_FAMILY_ID . ' IN (
					SELECT ' . FamilyTableMap::COL_ID . ' FROM ' . FamilyTableMap::TABLE_NAME . ' WHERE ' . FamilyTableMap::COL_STATE . ' = ?
				)',
				$filter->countryId,
			);
		}

		$this->addPeriod($conditions, $filter);

		return $conditions;
	}

	private function addPeriod(SqlConditions $conditions, TurnusListFilter $filter): void
	{
		$today = $this->clock->now()->format('Y-m-d');

		// "Finished" wins over the chosen status only in a list sorted by a date.
		if ($filter->isFinished && ($filter->isSortedByDate || $filter->statusId === null)) {
			$conditions
				->add('t.' . TurnusTableMap::COL_STATUS . ' = ?', TurnusStatus::FINISHED)
				->add('t.' . TurnusTableMap::COL_DATE_TO . ' <= ?', $today);

			return;
		}

		if ($filter->statusId !== null) {
			$conditions->add('t.' . TurnusTableMap::COL_STATUS . ' = ?', $filter->statusId);

			return;
		}

		$conditions->add('t.' . TurnusTableMap::COL_STATUS . ' NOT IN (?, ?)', TurnusStatus::FINISHED, TurnusStatus::STORNO);
		if ($filter->isSortedByDate) {
			$conditions->add('(t.' . TurnusTableMap::COL_DATE_TO . ' >= ? OR t.' . TurnusTableMap::COL_DATE_TO . ' IS NULL)', $today);
		}
	}
}
