<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Todo\TodoClosedList;

use App\Model\Factory\PaginatorFactory;
use App\Model\Query\PageRequest;
use App\Model\Query\Todo\TodoListFilter;
use App\Model\Query\Todo\TodoListQuery;
use App\Model\Security\Authorization\TodoAccessPolicy;
use Nette\Application\UI\Control;

/**
 * Paged list of the done tasks. The filter must be set before the list is rendered.
 */
class TodoClosedListControl extends Control
{
	private const int ITEMS_PER_PAGE = 30;

	private int $page = 1;

	private TodoListFilter $filter;

	public function __construct(
		private readonly TodoListQuery $todoListQuery,
		private readonly TodoAccessPolicy $policy,
		private readonly PaginatorFactory $paginatorFactory,
	) {
	}

	public function setPage(int $page): static
	{
		$this->page = max(1, $page);

		return $this;
	}

	public function setFilter(TodoListFilter $filter): static
	{
		$this->filter = $filter;

		return $this;
	}

	public function render(): void
	{
		$result = $this->todoListQuery->findClosed(
			$this->filter,
			$this->policy->getViewer(),
			new PageRequest($this->page, self::ITEMS_PER_PAGE),
		);

		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/TodoClosedListControl.latte');
		$template->rows = $result->items;
		$template->paginator = $this->paginatorFactory->create(
			$this->page,
			$result->totalCount,
			self::ITEMS_PER_PAGE,
			'this',
			$this->filter->statusId === null ? [] : ['status' => $this->filter->statusId],
		);
		$template->canManage = $this->policy->canManage();
		$template->render();
	}
}
