<?php declare(strict_types=1);

namespace Tests\Unit\Model\Security;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Security\Authorization\AuthorizatorFactory;
use App\Model\Security\Authorization\UserAccessPolicy;
use Nette\Security\IIdentity;
use Nette\Security\SimpleIdentity;
use Nette\Security\User;
use Nette\Security\UserStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PHPUnit\TestCase;

/**
 * Who may touch which account. The expectation is written here, not derived from the ACL.
 */
final class UserAccessPolicyTest extends TestCase
{
	private const int ActorId = 101;
	private const int OtherId = 202;

	/**
	 * Actor and the roles of other accounts the actor may manage.
	 *
	 * @return iterable<string, array{UserRole, list<UserRole>}>
	 */
	public static function manageableRoles(): iterable
	{
		yield 'junior' => [UserRole::DEALER_JUNIOR, []];
		yield 'manager' => [UserRole::DEALER, []];
		yield 'CEO' => [UserRole::CEO, [UserRole::DEALER_JUNIOR, UserRole::DEALER, UserRole::CEO]];
		yield 'admin' => [UserRole::ADMIN, UserRole::cases()];
	}

	/**
	 * @param list<UserRole> $manageable
	 */
	#[DataProvider('manageableRoles')]
	public function testAccountsOfOthersAreManagedOnlyByTheRolesWithTheRight(UserRole $actor, array $manageable): void
	{
		$policy = new UserAccessPolicy($this->createUser($actor));

		self::assertSame($manageable !== [], $policy->canManageUsers());
		self::assertSame($actor === UserRole::ADMIN, $policy->canManageAdmins());
		self::assertFalse($policy->isOwnAccount(self::OtherId));
		self::assertFalse($policy->canChangeOwnPassword(self::OtherId));

		foreach (UserRole::cases() as $target) {
			$allowed = in_array($target, $manageable, true);
			$permission = $target->getPermissionId();

			self::assertSame($allowed, $policy->canEditProfile(self::OtherId, $permission), 'profile of ' . $target->value);
			self::assertSame($allowed, $policy->canEditAccess($permission), 'access of ' . $target->value);
			self::assertSame($allowed, $policy->canResetPassword(self::OtherId, $permission), 'password of ' . $target->value);
			self::assertSame($allowed, $policy->canAssignPermission($permission), 'giving the role ' . $target->value);
		}
	}

	/**
	 * @return iterable<string, array{UserRole}>
	 */
	public static function roles(): iterable
	{
		foreach (UserRole::cases() as $role) {
			yield $role->value => [$role];
		}
	}

	#[DataProvider('roles')]
	public function testEverybodyHasTheOwnProfileAndPasswordButNotTheOwnRole(UserRole $actor): void
	{
		$policy = new UserAccessPolicy($this->createUser($actor));
		$permission = $actor->getPermissionId();

		self::assertTrue($policy->isOwnAccount(self::ActorId));
		self::assertTrue($policy->canEditProfile(self::ActorId, $permission));
		self::assertTrue($policy->canChangeOwnPassword(self::ActorId));
		self::assertFalse($policy->canResetPassword(self::ActorId, $permission));
		self::assertSame(
			in_array($actor, [UserRole::CEO, UserRole::ADMIN], true),
			$policy->canEditAccess($permission),
		);
	}

	public function testGuestMayDoNothingEvenWithTheIdOfTheLastSession(): void
	{
		// The identity stays in the session, only the login ends.
		$user = $this->createUser(UserRole::ADMIN);
		$user->logout();
		self::assertSame(self::ActorId, $user->getId());
		$policy = new UserAccessPolicy($user);

		self::assertFalse($policy->isOwnAccount(self::ActorId));
		self::assertFalse($policy->canChangeOwnPassword(self::ActorId));
		self::assertFalse($policy->canManageUsers());
		self::assertFalse($policy->canManageAdmins());
		foreach (UserRole::cases() as $target) {
			$permission = $target->getPermissionId();
			self::assertFalse($policy->canEditProfile(self::ActorId, $permission));
			self::assertFalse($policy->canEditAccess($permission));
			self::assertFalse($policy->canResetPassword(self::OtherId, $permission));
			self::assertFalse($policy->canAssignPermission($permission));
		}
	}

	/**
	 * Signed-in user with the real ACL and a session kept in memory.
	 */
	private function createUser(UserRole $role): User
	{
		$storage = new class implements UserStorage {
			private bool $authenticated = false;
			private ?IIdentity $identity = null;

			public function saveAuthentication(IIdentity $identity): void
			{
				$this->authenticated = true;
				$this->identity = $identity;
			}

			public function clearAuthentication(bool $clearIdentity): void
			{
				$this->authenticated = false;
				$this->identity = $clearIdentity ? null : $this->identity;
			}

			public function getState(): array
			{
				return [$this->authenticated, $this->identity, null];
			}

			public function setExpiration(?string $expire, bool $clearIdentity): void
			{
			}
		};

		$user = new User($storage, null, (new AuthorizatorFactory())->create());
		$user->login(new SimpleIdentity(self::ActorId, [$role->value]));

		return $user;
	}
}
