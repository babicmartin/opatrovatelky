<?php declare(strict_types=1);

namespace App\Model\Repository;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Query\User\AssignableUserSelectionFactory;
use App\Model\Table\PermissionTableMap;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;
use Nette\Database\Table\ActiveRow;

class UserRepository extends BaseRepository
{
	public function __construct(
		Explorer $database,
		DateService $dateService,
		private readonly AssignableUserSelectionFactory $assignableUserSelectionFactory,
	) {
		parent::__construct($database, $dateService);
	}

	protected function getTableName(): string
	{
		return UserTableMap::TABLE_NAME;
	}

	public function findById(int $id): ?ActiveRow
	{
		return $this->getItem($id);
	}

	/**
	 * People offered in a <select>: active users below the administrator, ordered by surname.
	 *
	 * @param list<int> $savedUserIds people already saved in the record; they stay on offer
	 *                                even as an administrator or after they were deactivated
	 * @return array<int, string>
	 */
	public function findOptions(array $savedUserIds = []): array
	{
		$options = [0 => '---'];
		$assignable = $this->assignableUserSelectionFactory->create()
			->where(UserTableMap::COL_ACTIVE, 1)
			->order(UserTableMap::COL_NAME . ' ASC');
		foreach ($assignable as $row) {
			$options[(int) $row->{UserTableMap::COL_ID}] = $this->formatOption($row);
		}

		$missingIds = array_values(array_filter(
			$savedUserIds,
			static fn (int $userId): bool => $userId > 0 && !isset($options[$userId]),
		));
		if ($missingIds === []) {
			return $options;
		}

		$saved = $this->findAll()
			->where(UserTableMap::COL_ID, $missingIds)
			->order(UserTableMap::COL_SECOND_NAME . ' ASC, ' . UserTableMap::COL_NAME . ' ASC');
		foreach ($saved as $row) {
			$options[(int) $row->{UserTableMap::COL_ID}] = $this->formatOption($row);
		}

		return $options;
	}

	private function formatOption(ActiveRow $row): string
	{
		return trim($row->{UserTableMap::COL_SECOND_NAME} . ' ' . $row->{UserTableMap::COL_NAME});
	}

	public function lockPasswordState(int $userId): ?Row
	{
		return $this->database->fetch(
			'SELECT ' . UserTableMap::COL_PASSWORD . ', ' . UserTableMap::COL_SESSION_VERSION . ', ' . UserTableMap::COL_PERMISSION
			. ' FROM ' . UserTableMap::TABLE_NAME . ' WHERE ' . UserTableMap::COL_ID . ' = ? FOR UPDATE',
			$userId,
		);
	}

	public function changePasswordHash(int $userId, #[\SensitiveParameter] string $hash): void
	{
		$this->findAll()->wherePrimary($userId)->update([
			UserTableMap::COL_PASSWORD => $hash,
			UserTableMap::COL_SESSION_VERSION . '+=' => 1,
		]);
	}

	public function rehashPassword(int $userId, int $verifiedVersion, #[\SensitiveParameter] string $hash): bool
	{
		return $this->findAll()->wherePrimary($userId)
			->where(UserTableMap::COL_SESSION_VERSION, $verifiedVersion)
			->update([UserTableMap::COL_PASSWORD => $hash]) === 1;
	}

	public function updateImage(int $userId, string $image): int
	{
		return $this->findAll()
			->where(UserTableMap::COL_ID, $userId)
			->update([UserTableMap::COL_IMAGE => $image]);
	}

	/**
	 * @return array<int, string>
	 */
	public function findPermissionOptions(bool $includeAdmin = true): array
	{
		$options = [];
		$rows = $this->database->table(PermissionTableMap::TABLE_NAME)
			->order(PermissionTableMap::COL_PERMISSION . ' ASC');

		if (!$includeAdmin) {
			$rows->where(PermissionTableMap::COL_PERMISSION . ' < ?', UserRole::ADMIN->getPermissionId());
		}

		foreach ($rows as $row) {
			$options[(int) $row->{PermissionTableMap::COL_PERMISSION}] = (string) $row->{PermissionTableMap::COL_NAME};
		}

		return $options;
	}

	public function createEmptyUser(string $passwordHash): int
	{
		$row = $this->insert([
			UserTableMap::COL_NAME => '',
			UserTableMap::COL_SECOND_NAME => '',
			UserTableMap::COL_ACRONYM => '',
			UserTableMap::COL_EMAIL => 'novy-uzivatel-' . date('YmdHis') . '@local.invalid',
			UserTableMap::COL_PASSWORD => $passwordHash,
			UserTableMap::COL_PERMISSION => UserRole::DEALER_JUNIOR->getPermissionId(),
			UserTableMap::COL_COLOR => '#8A2062',
			UserTableMap::COL_ACTIVE => 1,
			UserTableMap::COL_IMAGE => '',
		]);

		if (!$row instanceof ActiveRow) {
			throw new \RuntimeException('Používateľa sa nepodarilo vytvoriť.');
		}

		return (int) $row->{UserTableMap::COL_ID};
	}
}
