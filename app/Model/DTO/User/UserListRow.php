<?php declare(strict_types=1);

namespace App\Model\DTO\User;

/**
 * Account in the list of users.
 */
final readonly class UserListRow
{
	public function __construct(
		public int $id,
		public string $name,
		public string $acronym,
		public string $email,
		public string $color,
		public string $image,
		public int $permissionId,
		public string $permissionName,
		public bool $isActive,
	) {
	}
}
