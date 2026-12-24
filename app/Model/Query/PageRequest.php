<?php declare(strict_types=1);

namespace App\Model\Query;

/**
 * Which page of a list is wanted. A page past the end resolves to the last one.
 */
final readonly class PageRequest
{
	/** @var int<1, max> */
	public int $page;

	/** @var int<1, max> */
	public int $itemsPerPage;

	public function __construct(int $page, int $itemsPerPage)
	{
		$this->page = max(1, $page);
		$this->itemsPerPage = max(1, $itemsPerPage);
	}

	/** @return int<0, max> */
	public function getOffset(int $totalCount): int
	{
		$lastPage = max(1, (int) ceil($totalCount / $this->itemsPerPage));

		return (min($this->page, $lastPage) - 1) * $this->itemsPerPage;
	}
}
