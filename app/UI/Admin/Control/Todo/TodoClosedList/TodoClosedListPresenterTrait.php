<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Todo\TodoClosedList;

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
		$control->setStatusFilter($statusParam !== null ? (int) $statusParam : null);

		return $control;
	}
}
