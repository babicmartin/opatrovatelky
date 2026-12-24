<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Todo\TodoClosedList;

use App\Model\Query\Todo\TodoListFilter;

trait TodoClosedListPresenterTrait
{
	private TodoClosedListControlFactory $todoClosedListControlFactory;

	public function injectTodoClosedListControlFactory(
		TodoClosedListControlFactory $todoClosedListControlFactory,
	): void {
		$this->todoClosedListControlFactory = $todoClosedListControlFactory;
	}

	protected function createComponentTodoClosedList(): TodoClosedListControl
	{
		$control = $this->todoClosedListControlFactory->create();
		$control->setPage($this->getParameter('page') !== null ? (int) $this->getParameter('page') : 1);

		$statusParam = $this->getParameter('status');
		$control->setFilter(new TodoListFilter($statusParam !== null ? (int) $statusParam : null));

		return $control;
	}
}
