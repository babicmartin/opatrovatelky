<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Project\ProjectList;

use App\Model\Enum\Family\FamilyType;
use App\UI\Admin\Control\Family\FamilyList\FamilyListFilterPresenterTrait;

trait ProjectListPresenterTrait
{
	use FamilyListFilterPresenterTrait;

	private ProjectListControlFactory $projectListControlFactory;

	public function injectProjectListControlFactory(
		ProjectListControlFactory $projectListControlFactory,
	): void {
		$this->projectListControlFactory = $projectListControlFactory;
	}

	protected function createComponentProjectList(): ProjectListControl
	{
		return $this->projectListControlFactory->create()
			->setPage($this->getParameter('page') !== null ? (int) $this->getParameter('page') : 1)
			->setFilter($this->createFamilyListFilter(FamilyType::PROJECT));
	}
}
