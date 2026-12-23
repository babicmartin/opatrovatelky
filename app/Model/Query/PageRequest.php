<?php declare(strict_types=1);

namespace App\Model\Query;

/**
 * Which page of a list is wanted. A page past the end resolves to the last one.
 */
final readonly class PageRequest
{
	public int $page;

	public int $itemsPerPage;

	public function __construct(int $page, int $itemsPerPage)
	{
		$this->page = max(1, $page);
		$this->itemsPerPage = max(1, $itemsPerPage);
	}

	public function getOffset(int $totalCount): int
	{
		$lastPage = max(1, (int) ceil($totalCount / $this->itemsPerPage));

		return (min($this->page, $lastPage) - 1) * $this->itemsPerPage;
	}
}
