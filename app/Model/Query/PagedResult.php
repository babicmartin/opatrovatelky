<?php declare(strict_types=1);

namespace App\Model\Query;

/**
 * One page of a list and the number of all records that match the filter.
 *
 * @template T of object
 */
final readonly class PagedResult
{
	/**
	 * @param list<T> $items
	 */
	public function __construct(
		public array $items,
		public int $totalCount,
	) {
	}
}
