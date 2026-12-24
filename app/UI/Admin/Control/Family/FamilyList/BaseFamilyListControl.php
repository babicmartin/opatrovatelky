<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Family\FamilyList;

use App\Model\DTO\Family\FamilyListRow;
use App\Model\Factory\PaginatorFactory;
use App\Model\Query\Family\FamilyListFilter;
use App\Model\Query\Family\FamilyListQuery;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Utils\Paginator\Paginator;
use Nette\Application\UI\Control;

/**
 * Paged list of families or projects, both live in one table. The filter says which of them
 * and must be set before the list is rendered; a module adds only its template.
 */
abstract class BaseFamilyListControl extends Control
{
	private const int ITEMS_PER_PAGE = 50;

	private int $page = 1;

	private FamilyListFilter $filter;

	/** @var PagedResult<FamilyListRow>|null */
	private ?PagedResult $result = null;

	public function __construct(
		private readonly FamilyListQuery $familyListQuery,
		private readonly PaginatorFactory $paginatorFactory,
	) {
	}

	abstract protected function getTemplateFile(): string;

	public function setPage(int $page): static
	{
		$this->page = max(1, $page);

		return $this;
	}

	public function setFilter(FamilyListFilter $filter): static
	{
		$this->filter = $filter;

		return $this;
	}

	public function render(): void
	{
		$result = $this->getResult();

		$template = $this->getTemplate();
		$template->setFile($this->getTemplateFile());
		$template->rows = $result->items;
		$template->resultCount = $result->totalCount;
		$template->paginator = $this->createPaginator($result->totalCount);
		$template->render();
	}

	/**
	 * @return PagedResult<FamilyListRow>
	 */
	private function getResult(): PagedResult
	{
		return $this->result ??= $this->familyListQuery->find($this->filter, new PageRequest($this->page, self::ITEMS_PER_PAGE));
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
					'country' => $this->filter->countryId,
					'partner' => $this->filter->partnerId,
					'city' => $this->filter->city,
					'status' => $this->filter->statusId,
					'user' => $this->filter->userId,
					'first-letter' => $this->filter->firstLetter,
				],
				static fn (int|string|null $value): bool => $value !== null && $value !== '',
			),
		);
	}
}
