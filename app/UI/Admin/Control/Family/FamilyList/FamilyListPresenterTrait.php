<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Family\FamilyList;

use App\Model\Enum\Family\FamilyType;

trait FamilyListPresenterTrait
{
	use FamilyListFilterPresenterTrait;

	private FamilyListControlFactory $familyListControlFactory;

	public function injectFamilyListControlFactory(
		FamilyListControlFactory $familyListControlFactory,
	): void {
		$this->familyListControlFactory = $familyListControlFactory;
	}

	protected function createComponentFamilyList(): FamilyListControl
	{
		return $this->familyListControlFactory->create()
			->setPage($this->getParameter('page') !== null ? (int) $this->getParameter('page') : 1)
			->setFilter($this->createFamilyListFilter(FamilyType::FAMILY));
	}
}
