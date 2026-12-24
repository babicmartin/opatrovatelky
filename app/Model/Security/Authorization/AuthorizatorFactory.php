<?php declare(strict_types = 1);

namespace App\Model\Security\Authorization;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\UserRole\UserRole;
use Nette\Security\Permission;

/**
 * The only place that says which role may use which module or action.
 * The table `sany_pages` drives the menu only and grants nothing.
 *
 * When the role alone does not decide and the answer depends on the record (whose it is, whom it concerns),
 * the rule belongs to the `*AccessPolicy` of that domain in this directory.
 */
final class AuthorizatorFactory
{
	/**
	 * Lowest role that may use the resource. A role also has everything of the roles above it in this list
	 * (DEALER_JUNIOR → DEALER → CEO → ADMIN). ADMIN may use every resource, listed here or not;
	 * a resource that is not listed is for ADMIN only (USER_MANAGEMENT_ADMIN).
	 *
	 * @var array<string, list<Resource>>
	 */
	private const array ROLE_RESOURCES = [
		UserRole::DEALER_JUNIOR->value => [
			Resource::HOME,
			Resource::BABYSITTER,
			Resource::FAMILY,
			Resource::WORKER,
			Resource::PROJECT,
			Resource::TURNUS,
			Resource::STATS,
			Resource::TODO,
			Resource::PROPOSAL,
			Resource::MISSING,
		],
		UserRole::DEALER->value => [
			Resource::PARTNER,
			Resource::AGENCY,
		],
		UserRole::CEO->value => [
			Resource::SETTINGS,
			Resource::COUNTRY,
			Resource::USER_MANAGEMENT,
			Resource::TRANSLATION,
			Resource::FAMILY_MANAGEMENT,
			Resource::FAMILY_DELETE,
			Resource::WORKER_MANAGEMENT,
			Resource::BABYSITTER_VIDEO_DELETE,
			Resource::TODO_VIEW_ALL,
			Resource::MISSING_MANAGE_ALL,
			Resource::CHANGE_LOG,
			Resource::LOGIN_LOG,
			Resource::PARTNER_FAMILY,
			Resource::DELETED_RECORD,
		],
	];

	public function create(): Permission
	{
		$acl = new Permission();

		$acl->addRole('guest');
		$acl->addRole(UserRole::DEALER_JUNIOR->value);
		$acl->addRole(UserRole::DEALER->value, UserRole::DEALER_JUNIOR->value);
		$acl->addRole(UserRole::CEO->value, UserRole::DEALER->value);
		$acl->addRole(UserRole::ADMIN->value, UserRole::CEO->value);

		foreach (Resource::cases() as $resource) {
			$acl->addResource($resource->value);
		}

		$acl->allow(UserRole::ADMIN->value);

		foreach (self::ROLE_RESOURCES as $role => $resources) {
			foreach ($resources as $resource) {
				$acl->allow($role, $resource->value);
			}
		}

		return $acl;
	}
}
