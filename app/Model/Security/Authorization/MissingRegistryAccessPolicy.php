<?php declare(strict_types=1);

namespace App\Model\Security\Authorization;

use App\Model\DTO\MissingRegistry\MissingRegistryRecord;
use App\Model\Enum\Acl\Resource;
use App\Model\Repository\UserRepository;
use App\Model\Utils\Date\DateService;
use DateTimeImmutable;
use Nette\Security\User;
use Psr\Clock\ClockInterface;

/**
 * Who may touch which record of the absence registry.
 *
 * Everybody with the module sees the whole team. A record may be created, changed and deleted
 * by its owner while it is open; a role with Resource::MISSING_MANAGE_ALL (CEO, ADMIN) manages
 * the records of everybody, confirms the doctor's paper and changes closed records.
 *
 * A record is closed for its owner when the doctor's paper was handed in, or when it starts
 * more than LOCK_DAYS days before today. The acting user is always the logged-in one, never a value from the request.
 */
final readonly class MissingRegistryAccessPolicy
{
	public const int LOCK_DAYS = 14;

	public function __construct(
		private User $user,
		private UserRepository $userRepository,
		private DateService $dateService,
		private ClockInterface $clock,
	) {
	}

	public function canView(): bool
	{
		return $this->user->isLoggedIn() && $this->user->isAllowed(Resource::MISSING->value);
	}

	public function canManageAll(): bool
	{
		return $this->canView() && $this->user->isAllowed(Resource::MISSING_MANAGE_ALL->value);
	}

	/**
	 * Only who manages all records confirms that the doctor's paper was handed in.
	 */
	public function canManageDoctorNote(): bool
	{
		return $this->canManageAll();
	}

	public function getCurrentUserId(): int
	{
		$id = $this->user->isLoggedIn() ? $this->user->getId() : null;

		return is_numeric($id) ? (int) $id : 0;
	}

	public function canEdit(MissingRegistryRecord $record): bool
	{
		return $this->canManageAll() || ($this->isOwnUserId($record->userId) && !$this->isLocked($record));
	}

	/**
	 * Is the record closed for an owner without the manage-all right?
	 */
	public function isLocked(MissingRegistryRecord $record): bool
	{
		return $record->doctorNoteDelivered
			|| ($record->dateFrom !== null && !$this->isAfterLock($record->dateFrom));
	}

	/**
	 * First day that is still open; the days before it are closed for everybody but who manages all records.
	 */
	public function getLockedBefore(): DateTimeImmutable
	{
		$today = $this->dateService->createDateTimeImmutable($this->clock->now()->format('Y-m-d'));

		return $this->dateService->subtractDays($today, self::LOCK_DAYS);
	}

	/**
	 * May the current user start a record on this day?
	 */
	public function isDateOpen(DateTimeImmutable $date): bool
	{
		return $this->canManageAll() || $this->isAfterLock($date);
	}

	/**
	 * The people, out of the given ones, whose records the current user may create.
	 *
	 * @param list<int> $userIds
	 * @return list<int>
	 */
	public function filterManageableUserIds(array $userIds): array
	{
		if ($this->canManageAll()) {
			$assignable = $this->getAssignableUsers();

			return array_values(array_filter($userIds, static fn (int $userId): bool => isset($assignable[$userId])));
		}

		return array_values(array_filter($userIds, $this->isOwnUserId(...)));
	}

	/**
	 * Whose record it will be. Without the manage-all right the answer is always the current user,
	 * whatever was requested. With it the requested person must be assignable; 0 ("nobody yet")
	 * and the present owner of the record are accepted as well. Null means the request is refused.
	 */
	public function resolveTargetUserId(?int $requestedUserId, ?MissingRegistryRecord $record = null): ?int
	{
		if (!$this->canView()) {
			return null;
		}

		if (!$this->canManageAll()) {
			return $this->getCurrentUserId();
		}

		$requestedUserId ??= $record === null ? 0 : $record->userId;

		return $requestedUserId === 0
			|| $requestedUserId === $record?->userId
			|| isset($this->getAssignableUsers()[$requestedUserId])
				? $requestedUserId
				: null;
	}

	/**
	 * People who may get a new record: the active ones below the administrator.
	 *
	 * @return array<int, string> user id => full name
	 */
	public function getAssignableUsers(): array
	{
		return $this->getSelectableUsers([]);
	}

	/**
	 * Items of the field "Kto". Somebody deactivated keeps the old records and those stay editable,
	 * so the owners of the shown records are on offer too. It is only an offer:
	 * resolveTargetUserId() decides whose the record may be.
	 *
	 * @param list<int> $recordUserIds owners of the shown records
	 * @return array<int, string> user id => full name
	 */
	public function getSelectableUsers(array $recordUserIds): array
	{
		$users = $this->userRepository->findOptions($recordUserIds);
		unset($users[0]);

		return $users;
	}

	public function isOwnUserId(int $userId): bool
	{
		return $userId > 0 && $this->canView() && $userId === $this->getCurrentUserId();
	}

	/**
	 * Compared as calendar days, so the time zone of the clock does not matter.
	 */
	private function isAfterLock(DateTimeImmutable $date): bool
	{
		return $date->format('Y-m-d') >= $this->getLockedBefore()->format('Y-m-d');
	}
}
