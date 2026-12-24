<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Worker\WorkerList;

use App\Model\Enum\Babysitter\PersonType;
use App\UI\Admin\Control\Babysitter\BabysitterList\BabysitterListFilterPresenterTrait;

trait WorkerListPresenterTrait
{
	use BabysitterListFilterPresenterTrait;

	private WorkerListControlFactory $workerListControlFactory;

	public function injectWorkerListControlFactory(
		WorkerListControlFactory $workerListControlFactory,
	): void {
		$this->workerListControlFactory = $workerListControlFactory;
	}

	protected function createComponentWorkerList(): WorkerListControl
	{
		return $this->workerListControlFactory->create()
			->setPage($this->getParameter('page') !== null ? (int) $this->getParameter('page') : 1)
			->setFilter($this->createBabysitterListFilter(PersonType::WORKER));
	}
}
