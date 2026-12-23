<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Todo\TodoActiveList;

trait TodoActiveListPresenterTrait
{
	private TodoActiveListControlFactory $todoActiveListControlFactory;

	public function injectTodoActiveListControlFactory(
		TodoActiveListControlFactory $todoActiveListControlFactory,
	): void {
		$this->todoActiveListControlFactory = $todoActiveListControlFactory;
	}

	protected function createComponentTodoActiveList(): TodoActiveListControl
	{
		$control = $this->todoActiveListControlFactory->create();

		$statusParam = $this->getParameter('status');
		$control->setStatusFilter($statusParam !== null ? (int) $statusParam : null);

		return $control;
	}
}
