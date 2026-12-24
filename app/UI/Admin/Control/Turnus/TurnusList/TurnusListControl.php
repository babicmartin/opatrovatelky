<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Turnus\TurnusList;

use App\Model\DTO\Turnus\TurnusListRow;
use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Turnus\TurnusListOrder;
use App\Model\Factory\PaginatorFactory;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Query\Turnus\TurnusListFilter;
use App\Model\Query\Turnus\TurnusListQuery;
use App\Model\Utils\Paginator\Paginator;
use Nette\Application\UI\Control;
use Nette\Security\User;

/**
 * Paged list of turnuses. The filter must be set before the list is rendered.
 */
class TurnusListControl extends Control
{
	private const int ITEMS_PER_PAGE = 50;

	private int $page = 1;

	private TurnusListFilter $filter;

	private ?TurnusListOrder $order = null;

	/** @var PagedResult<TurnusListRow>|null */
	private ?PagedResult $result = null;

	public function __construct(
		private readonly TurnusListQuery $turnusListQuery,
		private readonly PaginatorFactory $paginatorFactory,
		private readonly User $user,
	) {
	}

	public function setPage(int $page): static
	{
		$this->page = max(1, $page);

		return $this;
	}

	public function setFilter(TurnusListFilter $filter): static
	{
		$this->filter = $filter;

		return $this;
	}

	public function setOrder(?TurnusListOrder $order): static
	{
		$this->order = $order;

		return $this;
	}

	public function render(): void
	{
		if (!$this->user->isAllowed(Resource::TURNUS->value)) {
			$this->getPresenter()->error('Prístup zamietnutý', 403);
		}

		$result = $this->getResult();

		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/TurnusListControl.latte');
		$template->rows = $result->items;
		$template->resultCount = $result->totalCount;
		$template->paginator = $this->createPaginator($result->totalCount);
		$template->filter = $this->filter;
		$template->order = $this->order;
		$template->canOpenFamily = $this->user->isAllowed(Resource::FAMILY->value);
		$template->canOpenBabysitter = $this->user->isAllowed(Resource::BABYSITTER->value);
		$template->canOpenTurnus = $this->user->isAllowed(Resource::TURNUS->value);
		$template->render();
	}

	/**
	 * @return PagedResult<TurnusListRow>
	 */
	private function getResult(): PagedResult
	{
		return $this->result ??= $this->turnusListQuery->find($this->filter, $this->order, new PageRequest($this->page, self::ITEMS_PER_PAGE));
	}

	private function createPaginator(int $totalCount): Paginator
	{
		return $this->paginatorFactory->create(
			$this->page,
			$totalCount,
			self::ITEMS_PER_PAGE,
			'this',
			array_filter(
				[
					'finish' => $this->filter->isFinished ? 1 : null,
					'status' => $this->filter->statusId,
					'country' => $this->filter->countryId,
					'agency' => $this->filter->agencyId,
					'order' => $this->order?->value,
				],
				static fn (?int $value): bool => $value !== null,
			),
		);
	}
}
