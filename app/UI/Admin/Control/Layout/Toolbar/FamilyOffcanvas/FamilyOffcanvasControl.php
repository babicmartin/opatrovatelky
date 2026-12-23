<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Layout\Toolbar\FamilyOffcanvas;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Family\FamilyType;
use App\Model\Query\Family\FamilyCountQuery;
use App\Model\Query\Family\FamilyListQuery;
use Nette\Application\UI\Control;
use Nette\Security\User;

class FamilyOffcanvasControl extends Control
{
	private const int LAST_FAMILIES = 5;

	public function __construct(
		private readonly FamilyListQuery $familyListQuery,
		private readonly FamilyCountQuery $familyCountQuery,
		private readonly User $user,
	) {
	}

	public function render(): void
	{
		// The panel sits in the layout of every page, so it checks the module permission itself.
		if (!$this->user->isLoggedIn() || !$this->user->isAllowed(Resource::FAMILY->value)) {
			return;
		}

		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/FamilyOffcanvasControl.latte');
		$template->lastFamilies = $this->familyListQuery->findLast(FamilyType::FAMILY, self::LAST_FAMILIES);
		$template->statusItems = $this->familyCountQuery->countByStatus(FamilyType::FAMILY);
		$template->countryItems = $this->familyCountQuery->countByCountry(FamilyType::FAMILY);
		$template->render();
	}
}
