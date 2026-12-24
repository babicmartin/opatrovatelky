<?php declare(strict_types=1);

namespace App\Model\Enum\Todo;

/**
 * Known IDs from sn_status_todo that carry business meaning.
 */
final class TodoStatus
{
	/** The task is closed and moves to the list of the closed ones. */
	public const int DONE = 1;


	private function __construct()
	{
	}
}
