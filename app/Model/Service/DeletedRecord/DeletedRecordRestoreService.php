<?php declare(strict_types=1);

namespace App\Model\Service\DeletedRecord;

use App\Model\Enum\DeletedRecord\RestoreResult;
use App\Model\Repository\FamilyRepository;
use App\Model\Repository\TurnusRepository;
use App\Model\Service\Audit\ChangeAuditLogger;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\TurnusTableMap;

/**
 * Returns a deleted record to everyday work and logs who did it. Who may do it is checked by the caller.
 */
final readonly class DeletedRecordRestoreService
{
	public function __construct(
		private FamilyRepository $familyRepository,
		private TurnusRepository $turnusRepository,
		private ChangeAuditLogger $changeAuditLogger,
	) {
	}

	/**
	 * A family or a project.
	 */
	public function restoreFamily(int $id): RestoreResult
	{
		if (!$this->familyRepository->restore($id)) {
			return RestoreResult::NOT_FOUND;
		}

		$this->changeAuditLogger->logUpdated('family.shortInfo', FamilyTableMap::TABLE_NAME, $id, 'Zmazané', 'Obnovené');

		return RestoreResult::RESTORED;
	}

	public function restoreTurnus(int $id): RestoreResult
	{
		if (!$this->turnusRepository->restore($id)) {
			return $this->turnusRepository->isDeleted($id) ? RestoreResult::FAMILY_DELETED : RestoreResult::NOT_FOUND;
		}

		$this->changeAuditLogger->logUpdated('turnus.update', TurnusTableMap::TABLE_NAME, $id, 'Zmazané', 'Obnovené');

		return RestoreResult::RESTORED;
	}
}
