<?php declare(strict_types=1);

namespace App\Model\Security\Authorization;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\UserRole\UserRole;
use Nette\Security\User;

/**
 * Who may touch which user account.
 *
 * Everybody edits the own profile and changes the own password. Accounts of others, roles and the active flag
 * need Resource::USER_MANAGEMENT. An administrator's account, and the administrator role itself, may be touched
 * or given only with Resource::USER_MANAGEMENT_ADMIN.
 *
 * $targetPermission is always the permission stored in the database for the target account, never a value from the request.
 */
final readonly class UserAccessPolicy
{
	public function __construct(
		private User $user,
	) {
	}

	/**
	 * May open the list of accounts and create a new one.
	 */
	public function canManageUsers(): bool
	{
		return $this->user->isLoggedIn() && $this->user->isAllowed(Resource::USER_MANAGEMENT->value);
	}

	public function canManageAdmins(): bool
	{
		return $this->canManageUsers() && $this->user->isAllowed(Resource::USER_MANAGEMENT_ADMIN->value);
	}

	public function canEditProfile(int $targetUserId, int $targetPermission): bool
	{
		return $this->isOwnAccount($targetUserId) || $this->canManagePermission($targetPermission);
	}

	/**
	 * Role and active flag. The own account is no exception: nobody changes the own role without the management right.
	 */
	public function canEditAccess(int $targetPermission): bool
	{
		return $this->canManagePermission($targetPermission);
	}

	/**
	 * May the current user give this role to an account?
	 */
	public function canAssignPermission(int $permission): bool
	{
		return $this->canManagePermission($permission);
	}

	/**
	 * Setting a new password without knowing the old one; the own password is changed only with the old one.
	 */
	public function canResetPassword(int $targetUserId, int $targetPermission): bool
	{
		return !$this->isOwnAccount($targetUserId) && $this->canManagePermission($targetPermission);
	}

	public function canChangeOwnPassword(int $targetUserId): bool
	{
		return $this->isOwnAccount($targetUserId);
	}

	public function isOwnAccount(int $targetUserId): bool
	{
		return $this->user->isLoggedIn() && $this->user->getId() === $targetUserId;
	}

	private function canManagePermission(int $permission): bool
	{
		return $permission === UserRole::ADMIN->getPermissionId()
			? $this->canManageAdmins()
			: $this->canManageUsers();
	}
}
