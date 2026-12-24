<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Todo\TodoActiveList;

use App\Model\Query\Todo\TodoListFilter;
use App\Model\Query\Todo\TodoListQuery;
use App\Model\Security\Authorization\TodoAccessPolicy;
use Nette\Application\UI\Control;

/**
 * List of the tasks that are not done, all on one page. The filter must be set before the list is rendered.
 */
class TodoActiveListControl extends Control
{
	private TodoListFilter $filter;

	public function __construct(
		private readonly TodoListQuery $todoListQuery,
		private readonly TodoAccessPolicy $policy,
	) {
	}

	public function setFilter(TodoListFilter $filter): static
	{
		$this->filter = $filter;

		return $this;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/TodoActiveListControl.latte');
		$template->rows = $this->todoListQuery->findOpen($this->filter, $this->policy->getViewer());
		$template->canManage = $this->policy->canManage();
		$template->render();
	}
}
