<?php declare(strict_types=1);

namespace App\Model\Form\DTO\Admin\UserManagement\UserProfileUpdate;

final readonly class UserEmailUpdateForm
{
	public function __construct(
		public string $email,
		#[\SensitiveParameter] public string $currentPassword,
	) {
	}
}
