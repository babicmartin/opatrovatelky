<?php declare(strict_types=1);

namespace App\Model\Security\Authorization;

use App\Model\Enum\Acl\Resource;
use App\Model\Query\Todo\TodoViewer;
use App\Model\Repository\TodoClientRepository;
use Nette\Security\User;

/**
 * Who may see and change which task.
 *
 * A task belongs to the person who gave it and to the two people who work on it; a task without any of them
 * belongs to everybody with the module. A role with Resource::TODO_VIEW_ALL (CEO, ADMIN) has all of them.
 * The record rule itself is a query, see TodoVisibilityConditionsFactory.
 */
final readonly class TodoAccessPolicy
{
	public function __construct(
		private User $user,
		private TodoClientRepository $todoClientRepository,
	) {
	}

	/**
	 * May create tasks and change those that canEdit() lets through.
	 */
	public function canManage(): bool
	{
		return $this->user->isLoggedIn() && $this->user->isAllowed(Resource::TODO->value);
	}

	public function canViewAll(): bool
	{
		return $this->canManage() && $this->user->isAllowed(Resource::TODO_VIEW_ALL->value);
	}

	/**
	 * The logged-in user, never a value from the request. Null for a guest.
	 */
	public function getCurrentUserId(): ?int
	{
		$id = $this->user->isLoggedIn() ? $this->user->getId() : null;

		return is_numeric($id) ? (int) $id : null;
	}

	/**
	 * Whose tasks the lists and the detail may read.
	 */
	public function getViewer(): TodoViewer
	{
		return new TodoViewer($this->getCurrentUserId(), $this->canViewAll());
	}

	/**
	 * False also for a task that does not exist.
	 */
	public function canEdit(int $todoId): bool
	{
		return $this->canManage()
			&& $this->todoClientRepository->isVisible($todoId, $this->getViewer());
	}
}
