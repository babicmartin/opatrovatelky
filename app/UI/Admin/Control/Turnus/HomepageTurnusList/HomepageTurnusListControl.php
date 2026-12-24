<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Turnus\HomepageTurnusList;

use App\Model\Query\Turnus\UpcomingTurnusQuery;
use Nette\Application\UI\Control;

class HomepageTurnusListControl extends Control
{
	public function __construct(
		private readonly UpcomingTurnusQuery $upcomingTurnusQuery,
	) {
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/HomepageTurnusListControl.latte');
		$template->upcomingStarts = $this->upcomingTurnusQuery->findStarts();
		$template->upcomingEnds = $this->upcomingTurnusQuery->findEnds();
		$template->render();
	}
}
