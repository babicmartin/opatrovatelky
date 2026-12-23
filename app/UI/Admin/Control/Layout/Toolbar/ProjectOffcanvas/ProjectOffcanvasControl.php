<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Layout\Toolbar\ProjectOffcanvas;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Family\FamilyType;
use App\Model\Query\Family\FamilyCountQuery;
use App\Model\Query\Family\FamilyListQuery;
use Nette\Application\UI\Control;
use Nette\Security\User;

class ProjectOffcanvasControl extends Control
{
	private const int LAST_PROJECTS = 5;

	public function __construct(
		private readonly FamilyListQuery $familyListQuery,
		private readonly FamilyCountQuery $familyCountQuery,
		private readonly User $user,
	) {
	}

	public function render(): void
	{
		// The panel sits in the layout of every page, so it checks the module permission itself.
		if (!$this->user->isLoggedIn() || !$this->user->isAllowed(Resource::PROJECT->value)) {
			return;
		}

		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/ProjectOffcanvasControl.latte');
		$template->lastProjects = $this->familyListQuery->findLast(FamilyType::PROJECT, self::LAST_PROJECTS);
		$template->statusItems = $this->familyCountQuery->countByStatus(FamilyType::PROJECT);
		$template->countryItems = $this->familyCountQuery->countByCountry(FamilyType::PROJECT);
		$template->render();
	}
}
