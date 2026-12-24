<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Babysitter\BabysitterList;

use App\Model\DTO\Babysitter\BabysitterListRow;
use App\Model\Factory\PaginatorFactory;
use App\Model\Query\Babysitter\BabysitterListFilter;
use App\Model\Query\Babysitter\BabysitterListQuery;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Service\Image\BabysitterPhotoFinder;
use App\Model\Utils\Paginator\Paginator;
use Nette\Application\UI\Control;

/**
 * Paged list of babysitters or workers, both live in one table. The filter says which of them
 * and must be set before the list is rendered; a module adds only its template.
 */
abstract class BaseBabysitterListControl extends Control
{
	private const int ITEMS_PER_PAGE = 50;
	private const string EMPTY_IMAGE_PATH = 'img/empty.jpg';

	private int $page = 1;

	private BabysitterListFilter $filter;

	/** @var PagedResult<BabysitterListRow>|null */
	private ?PagedResult $result = null;

	public function __construct(
		private readonly BabysitterListQuery $babysitterListQuery,
		private readonly PaginatorFactory $paginatorFactory,
		private readonly BabysitterPhotoFinder $babysitterPhotoFinder,
	) {
	}

	abstract protected function getTemplateFile(): string;

	public function setPage(int $page): static
	{
		$this->page = max(1, $page);

		return $this;
	}

	public function setFilter(BabysitterListFilter $filter): static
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
		$template->imagePaths = $this->findImagePaths($result->items);
		$template->resultCount = $result->totalCount;
		$template->paginator = $this->createPaginator($result->totalCount);
		$template->render();
	}

	/**
	 * @return PagedResult<BabysitterListRow>
	 */
	private function getResult(): PagedResult
	{
		return $this->result ??= $this->babysitterListQuery->find($this->filter, new PageRequest($this->page, self::ITEMS_PER_PAGE));
	}

	/**
	 * @param list<BabysitterListRow> $rows
	 * @return array<int, string> ID of the person => path of the photo or of the placeholder
	 */
	private function findImagePaths(array $rows): array
	{
		$paths = [];
		foreach ($rows as $row) {
			$paths[$row->id] = $this->babysitterPhotoFinder->find($row->image) ?? self::EMPTY_IMAGE_PATH;
		}

		return $paths;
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
					'language' => $this->filter->languageSkillId,
					'working-status' => $this->filter->workingStatusId,
					'gender' => $this->filter->genderId,
					'driver' => $this->filter->drivingLicenceId,
					'smoker' => $this->filter->smokerId,
					'agency' => $this->filter->agencyId,
					'status' => $this->filter->statusId,
					'first-letter' => $this->filter->firstLetter,
				],
				static fn (int|string|null $value): bool => $value !== null && $value !== '',
			),
		);
	}
}
