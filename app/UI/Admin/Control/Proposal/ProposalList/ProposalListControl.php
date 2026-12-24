<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Proposal\ProposalList;

use App\Model\Factory\PaginatorFactory;
use App\Model\Query\PageRequest;
use App\Model\Query\Proposal\ProposalListQuery;
use Nette\Application\UI\Control;

class ProposalListControl extends Control
{
	private const int ITEMS_PER_PAGE = 50;

	private int $page = 1;

	public function __construct(
		private readonly ProposalListQuery $proposalListQuery,
		private readonly PaginatorFactory $paginatorFactory,
	) {
	}

	public function setPage(int $page): static
	{
		$this->page = max(1, $page);

		return $this;
	}

	public function render(): void
	{
		$result = $this->proposalListQuery->find(new PageRequest($this->page, self::ITEMS_PER_PAGE));

		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/ProposalListControl.latte');
		$template->rows = $result->items;
		$template->paginator = $this->paginatorFactory->create($this->page, $result->totalCount, self::ITEMS_PER_PAGE, 'this');
		$template->render();
	}
}
