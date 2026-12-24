<?php declare(strict_types=1);

namespace Tests\Support\PHPUnit;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Security\Authorization\AuthorizatorFactory;
use Nette\Security\User;

/**
 * Takes rights away from a role while a callback runs, for pages that every real role may open.
 *
 * Host class must provide getContainer(): Nette\DI\Container (see ContainerTestCase).
 */
trait DeniedResourcesTrait
{
	/**
	 * @param list<Resource> $resources
	 * @param callable(): mixed $callback
	 */
	protected function withoutResources(UserRole $role, array $resources, callable $callback): void
	{
		$user = $this->getContainer()->getByType(User::class);
		$originalAuthorizator = $user->getAuthorizator();
		$acl = $this->getContainer()->getByType(AuthorizatorFactory::class)->create();
		foreach ($resources as $resource) {
			$acl->deny($role->value, $resource->value);
		}
		$user->setAuthorizator($acl);
		try {
			$callback();
		} finally {
			// The container is shared by all tests; a replaced authorizator must not leak out of this one.
			$user->setAuthorizator($originalAuthorizator);
		}
	}
}
