<?php declare(strict_types=1);

namespace App\Model\Query\Todo;

/**
 * Who reads the tasks. Made only by TodoAccessPolicy::getViewer() from the signed-in user, never from the request.
 */
final readonly class TodoViewer
{
	/**
	 * @param int|null $userId null = nobody is signed in
	 */
	public function __construct(
		public ?int $userId,
		public bool $canViewAll,
	) {
	}
}
