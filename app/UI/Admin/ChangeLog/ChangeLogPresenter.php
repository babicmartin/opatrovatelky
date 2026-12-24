<?php declare(strict_types=1);

namespace App\UI\Admin\ChangeLog;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Audit\ChangeLogAction;
use App\Model\Enum\Audit\ChangeLogSection;
use App\Model\Factory\PaginatorFactory;
use App\Model\Query\Audit\AuditUserQuery;
use App\Model\Query\Audit\ChangeLogFilter;
use App\Model\Query\Audit\ChangeLogQuery;
use App\Model\Query\PageRequest;
use App\Model\Utils\Date\DateService;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\AuditFilterPresenterTrait;

final class ChangeLogPresenter extends AdminPresenter
{
	use AuditFilterPresenterTrait;

	private const int ITEMS_PER_PAGE = 50;

	public function __construct(
		private readonly ChangeLogQuery $changeLogQuery,
		private readonly AuditUserQuery $auditUserQuery,
		private readonly PaginatorFactory $paginatorFactory,
		private readonly DateService $dateService,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::CHANGE_LOG->value;
	}

	public function actionDefault(?int $page = null): void
	{
		$filters = $this->readFilterTexts('user', 'dateFrom', 'dateTo', 'section', 'status', 'entity', 'q');
		$pageRequest = new PageRequest($page ?? 1, self::ITEMS_PER_PAGE);
		$result = $this->changeLogQuery->find($this->createFilter($filters), $pageRequest);

		$this->template->rows = $result->items;
		$this->template->filters = $filters;
		$this->template->userOptions = $this->auditUserQuery->findChangeLogUsers();
		$this->template->sectionOptions = ChangeLogSection::options();
		$this->template->actionOptions = ChangeLogAction::options();
		$this->template->paginator = $this->paginatorFactory->create(
			$pageRequest->page,
			$result->totalCount,
			$pageRequest->itemsPerPage,
			'this',
			$this->removeEmptyFilters($filters),
		);
	}

	/**
	 * @param array<string, string> $texts
	 */
	private function createFilter(array $texts): ChangeLogFilter
	{
		return new ChangeLogFilter(
			userId: $this->parseUserId($texts['user']),
			dateFrom: $this->dateService->tryCreateFromUserInput($texts['dateFrom']),
			dateTo: $this->dateService->tryCreateFromUserInput($texts['dateTo']),
			section: ChangeLogSection::tryFrom($texts['section']),
			action: ChangeLogAction::tryFrom($texts['status']),
			entity: $texts['entity'] !== '' ? $texts['entity'] : null,
			text: $texts['q'] !== '' ? $texts['q'] : null,
		);
	}
}
