<?php declare(strict_types=1);

namespace App\UI\Admin\LoginLog;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Audit\LoginEvent;
use App\Model\Factory\PaginatorFactory;
use App\Model\Query\Audit\AuditUserQuery;
use App\Model\Query\Audit\LoginLogFilter;
use App\Model\Query\Audit\LoginLogQuery;
use App\Model\Query\PageRequest;
use App\Model\Utils\Date\DateService;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\AuditFilterPresenterTrait;

final class LoginLogPresenter extends AdminPresenter
{
	use AuditFilterPresenterTrait;

	private const int ITEMS_PER_PAGE = 50;

	public function __construct(
		private readonly LoginLogQuery $loginLogQuery,
		private readonly AuditUserQuery $auditUserQuery,
		private readonly PaginatorFactory $paginatorFactory,
		private readonly DateService $dateService,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::LOGIN_LOG->value;
	}

	public function actionDefault(?int $page = null): void
	{
		$filters = $this->readFilterTexts('event', 'user', 'dateFrom', 'dateTo', 'ip', 'q');
		$pageRequest = new PageRequest($page ?? 1, self::ITEMS_PER_PAGE);
		$result = $this->loginLogQuery->find($this->createFilter($filters), $pageRequest);

		$this->template->rows = $result->items;
		$this->template->filters = $filters;
		$this->template->eventOptions = LoginEvent::options();
		$this->template->userOptions = $this->auditUserQuery->findLoginUsers();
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
	private function createFilter(array $texts): LoginLogFilter
	{
		return new LoginLogFilter(
			event: LoginEvent::tryFrom($texts['event']),
			userId: $this->parseUserId($texts['user']),
			dateFrom: $this->dateService->tryCreateFromUserInput($texts['dateFrom']),
			dateTo: $this->dateService->tryCreateFromUserInput($texts['dateTo']),
			ipAddress: $texts['ip'] !== '' ? $texts['ip'] : null,
			text: $texts['q'] !== '' ? $texts['q'] : null,
		);
	}
}
