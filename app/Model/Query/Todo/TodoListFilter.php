<?php declare(strict_types=1);

namespace App\Model\Query\Todo;

/**
 * Filter of the task lists; null means the filter is not set.
 */
final readonly class TodoListFilter
{
	/**
	 * @param int|null $statusId zero is a filter too: tasks without a status from the codelist
	 */
	public function __construct(
		public ?int $statusId = null,
	) {
	}
}
