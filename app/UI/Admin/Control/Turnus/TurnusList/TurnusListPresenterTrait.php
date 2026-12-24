<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Turnus\TurnusList;

use App\Model\Enum\Turnus\TurnusListOrder;
use App\Model\Query\Turnus\TurnusListFilter;

/**
 * Reads the filter and the order of the turnus list from the parameters of the page.
 */
trait TurnusListPresenterTrait
{
	private TurnusListControlFactory $turnusListControlFactory;

	public function injectTurnusListControlFactory(TurnusListControlFactory $turnusListControlFactory): void
	{
		$this->turnusListControlFactory = $turnusListControlFactory;
	}

	protected function createComponentTurnusList(): TurnusListControl
	{
		return $this->turnusListControlFactory->create()
			->setPage((int) $this->getParameter('page'))
			->setFilter($this->createTurnusListFilter())
			->setOrder($this->getTurnusListOrder());
	}

	private function createTurnusListFilter(): TurnusListFilter
	{
		return new TurnusListFilter(
			isFinished: (int) $this->getParameter('finish') === 1,
			isSortedByDate: $this->getTurnusListOrder() !== null,
			statusId: $this->getPositiveParameter('status'),
			countryId: $this->getPositiveParameter('country'),
			agencyId: $this->getPositiveParameter('agency'),
		);
	}

	/**
	 * An unknown order means the default one.
	 */
	private function getTurnusListOrder(): ?TurnusListOrder
	{
		return TurnusListOrder::tryFrom((int) $this->getParameter('order'));
	}

	/**
	 * Unlike the lists of people, zero means that the filter is not set.
	 */
	private function getPositiveParameter(string $name): ?int
	{
		$value = (int) $this->getParameter($name);

		return $value > 0 ? $value : null;
	}
}
