<?php declare(strict_types=1);

namespace App\UI\Admin\DeletedRecord;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\DeletedRecord\DeletedRecordTab;
use App\Model\Enum\DeletedRecord\RestoreResult;
use App\Model\Factory\PaginatorFactory;
use App\Model\Query\DeletedRecord\DeletedRecordQuery;
use App\Model\Query\PageRequest;
use App\Model\Service\DeletedRecord\DeletedRecordRestoreService;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Form\ConfirmedRestoreFormFactory;
use Closure;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;

/**
 * Deleted families, projects and turnuses, which no other page shows, and the way back for them.
 */
final class DeletedRecordPresenter extends AdminPresenter
{
	private const int ITEMS_PER_PAGE = 50;

	public function __construct(
		private readonly DeletedRecordQuery $deletedRecordQuery,
		private readonly DeletedRecordRestoreService $restoreService,
		private readonly ConfirmedRestoreFormFactory $confirmedRestoreFormFactory,
		private readonly PaginatorFactory $paginatorFactory,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::DELETED_RECORD->value;
	}

	public function actionDefault(string $tab = DeletedRecordTab::FAMILIES->value, ?int $page = null): void
	{
		$currentTab = DeletedRecordTab::tryFrom($tab);
		if ($currentTab === null) {
			$this->error('Záložka neexistuje.');
		}
		$pageRequest = new PageRequest($page ?? 1, self::ITEMS_PER_PAGE);
		$result = match ($currentTab) {
			DeletedRecordTab::FAMILIES => $this->deletedRecordQuery->findFamilies($pageRequest),
			DeletedRecordTab::TURNUSES => $this->deletedRecordQuery->findTurnuses($pageRequest),
		};

		$this->template->tabs = DeletedRecordTab::cases();
		$this->template->currentTab = $currentTab;
		$this->template->rows = $result->items;
		$this->template->totalCount = $result->totalCount;
		$this->template->paginator = $this->paginatorFactory->create(
			$pageRequest->page,
			$result->totalCount,
			self::ITEMS_PER_PAGE,
			'this',
			['tab' => $currentTab->value],
		);
	}

	/**
	 * @return Multiplier<Form>
	 */
	protected function createComponentRestoreFamilyForm(): Multiplier
	{
		return $this->createRestoreForms($this->restoreService->restoreFamily(...));
	}

	/**
	 * @return Multiplier<Form>
	 */
	protected function createComponentRestoreTurnusForm(): Multiplier
	{
		return $this->createRestoreForms($this->restoreService->restoreTurnus(...));
	}

	/**
	 * One form for each row, named by the ID of its record. The record is looked for only when the form is sent,
	 * a page with fifty of them would send fifty queries otherwise.
	 *
	 * @param Closure(int): RestoreResult $restore
	 * @return Multiplier<Form>
	 */
	private function createRestoreForms(Closure $restore): Multiplier
	{
		$this->assertCanRestore();

		return new Multiplier(fn (string $id): Form => $this->confirmedRestoreFormFactory->create(
			'Naozaj chcete záznam obnoviť?',
			function () use ($id, $restore): void {
				$this->assertCanRestore();
				$this->finishRestore(ctype_digit($id) ? $restore((int) $id) : RestoreResult::NOT_FOUND);
			},
		));
	}

	private function finishRestore(RestoreResult $result): never
	{
		if ($result === RestoreResult::NOT_FOUND) {
			$this->error('Zmazaný záznam neexistuje.');
		}

		match ($result) {
			RestoreResult::RESTORED => $this->flashMessage('Záznam bol obnovený.', 'success'),
			RestoreResult::FAMILY_DELETED => $this->flashMessage('Najprv obnovte rodinu.', 'danger'),
		};
		$this->redirect('this');
	}

	private function assertCanRestore(): void
	{
		if (!$this->getUser()->isAllowed(Resource::DELETED_RECORD->value)) {
			$this->error('Na obnovenie záznamu nemáte oprávnenie.', 403);
		}
	}
}
