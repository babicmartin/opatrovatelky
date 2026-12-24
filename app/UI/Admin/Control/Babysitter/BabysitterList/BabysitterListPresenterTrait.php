<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Babysitter\BabysitterList;

use App\Model\Enum\Babysitter\PersonType;

trait BabysitterListPresenterTrait
{
	use BabysitterListFilterPresenterTrait;

	private BabysitterListControlFactory $babysitterListControlFactory;

	public function injectBabysitterListControlFactory(
		BabysitterListControlFactory $babysitterListControlFactory,
	): void {
		$this->babysitterListControlFactory = $babysitterListControlFactory;
	}

	protected function createComponentBabysitterList(): BabysitterListControl
	{
		return $this->babysitterListControlFactory->create()
			->setPage($this->getParameter('page') !== null ? (int) $this->getParameter('page') : 1)
			->setFilter($this->createBabysitterListFilter(PersonType::BABYSITTER));
	}
}
