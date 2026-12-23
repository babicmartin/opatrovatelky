<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Stats\StatsOverview;

use App\Model\Enum\Stats\StatsSubject;
use App\Model\Query\Stats\StatsQuery;
use Nette\Application\UI\Control;

class StatsOverviewControl extends Control
{
	public function __construct(
		private readonly StatsQuery $statsQuery,
	) {
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/StatsOverviewControl.latte');
		$template->sections = [
			$this->createSection('Opatrovateľky', ':Admin:Babysitter:default', StatsSubject::BABYSITTER),
			$this->createSection('Rodiny', ':Admin:Family:default', StatsSubject::FAMILY),
			$this->createSection('Partneri', ':Admin:Partner:default', StatsSubject::PARTNER),
			$this->createSection('Agentúry', ':Admin:Agency:default', StatsSubject::AGENCY),
		];
		$template->render();
	}

	private function createSection(string $title, string $destination, StatsSubject $subject): StatsSection
	{
		return new StatsSection(
			$title,
			$destination,
			$this->statsQuery->countByStatus($subject),
			$this->statsQuery->countByCountry($subject),
		);
	}
}
