<?php declare(strict_types=1);

namespace Tests\Api;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Security\Authorization\TodoAccessPolicy;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\UserTableMap;
use Nette\Application\BadRequestException;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request as ApplicationRequest;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\UI\Presenter;
use Nette\Http\Helpers;
use Nette\Http\IResponse;
use Nette\Http\Request as HttpRequest;
use Nette\Http\UrlScript;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * Whose task may be opened and changed: the policy, the list, the page opened by URL and the autosave signal.
 */
final class TodoAccessContractTest extends DatabaseTestCase
{
	use PresenterWorkflowTrait;

	private const string Presenter = 'Admin:Todo';
	private const int StatusOpen = 2;

	/**
	 * Role, columns that hold the signed-in user, columns that hold a colleague, may the user have the task.
	 *
	 * @return iterable<string, array{UserRole, list<string>, list<string>, bool}>
	 */
	public static function tasks(): iterable
	{
		$from = TodoClientTableMap::COL_TODO_FROM_USER;
		$to1 = TodoClientTableMap::COL_TODO_TO_USER_1;
		$to2 = TodoClientTableMap::COL_TODO_TO_USER_2;

		foreach ([UserRole::DEALER_JUNIOR, UserRole::DEALER] as $role) {
			yield $role->value . ': given by the user' => [$role, [$from], [$to1], true];
			yield $role->value . ': first person working on it' => [$role, [$to1], [$from], true];
			yield $role->value . ': second person working on it' => [$role, [$to2], [$from, $to1], true];
			yield $role->value . ': belongs to nobody' => [$role, [], [], true];
			yield $role->value . ': given by a colleague' => [$role, [], [$from], false];
			yield $role->value . ': between colleagues' => [$role, [], [$from, $to1, $to2], false];
		}

		foreach ([UserRole::CEO, UserRole::ADMIN] as $role) {
			yield $role->value . ': between colleagues' => [$role, [], [$from, $to1, $to2], true];
		}
	}

	/**
	 * @param list<string> $ownColumns
	 * @param list<string> $colleagueColumns
	 */
	#[DataProvider('tasks')]
	public function testTaskIsAvailableOnlyToItsPeople(UserRole $role, array $ownColumns, array $colleagueColumns, bool $allowed): void
	{
		$userId = $this->loginAs($role);
		$todoId = $this->createTodo($userId, $ownColumns, $colleagueColumns);

		self::assertSame($allowed, $this->getContainer()->getByType(TodoAccessPolicy::class)->canEdit($todoId));
		self::assertSame($allowed, str_contains($this->renderPresenter(self::Presenter), 'Contract todo'));
		self::assertSame($allowed ? 200 : 403, $this->openUpdatePage($todoId));

		[$status, $payload] = $this->autosave($todoId, $todoId);

		self::assertSame($allowed ? 200 : 403, $status);
		self::assertSame($allowed ? ['success' => true] : null, $payload);
		self::assertSame($allowed ? 'Changed todo' : 'Contract todo', $this->readTitle($todoId));
		self::assertSame($allowed ? 1 : 0, $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*'));
	}

	public function testForeignTaskIsNotChangedFromThePageOfAnOwnTask(): void
	{
		$userId = $this->loginAs(UserRole::DEALER);
		$ownId = $this->createTodo($userId, [TodoClientTableMap::COL_TODO_FROM_USER], []);
		$foreignId = $this->createTodo($userId, [], [TodoClientTableMap::COL_TODO_FROM_USER]);

		[$status, $payload] = $this->autosave($ownId, $foreignId);

		self::assertSame(400, $status);
		self::assertFalse($payload['success'] ?? null);
		self::assertSame('Contract todo', $this->readTitle($foreignId));
		self::assertSame('Contract todo', $this->readTitle($ownId));
	}

	public function testGuestMayDoNothing(): void
	{
		$userId = $this->loginAs(UserRole::DEALER);
		$ownId = $this->createTodo($userId, [TodoClientTableMap::COL_TODO_FROM_USER], []);
		$nobodysId = $this->createTodo($userId, [], []);
		$this->logout();
		$policy = $this->getContainer()->getByType(TodoAccessPolicy::class);

		self::assertNull($policy->getCurrentUserId());
		self::assertFalse($policy->canManage());
		self::assertFalse($policy->canViewAll());
		self::assertFalse($policy->canEdit($ownId));
		self::assertFalse($policy->canEdit($nobodysId));

		[, $payload] = $this->autosave($ownId, $ownId);

		self::assertIsArray($payload);
		self::assertArrayNotHasKey('success', $payload);
		self::assertSame('Contract todo', $this->readTitle($ownId));
	}

	public function testTaskThatDoesNotExistIsRefused(): void
	{
		$this->loginAs(UserRole::ADMIN);

		self::assertFalse($this->getContainer()->getByType(TodoAccessPolicy::class)->canEdit(999_999));
		self::assertSame(403, $this->openUpdatePage(999_999));
	}

	/**
	 * @param list<string> $ownColumns
	 * @param list<string> $colleagueColumns
	 */
	private function createTodo(int $userId, array $ownColumns, array $colleagueColumns): int
	{
		$colleagueId = $colleagueColumns === [] ? 0 : TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'colleague@example.test',
			UserTableMap::COL_PERMISSION => UserRole::DEALER->getPermissionId(),
		]);

		return TestDatabase::insert(TodoClientTableMap::TABLE_NAME, [
			TodoClientTableMap::COL_TITLE => 'Contract todo',
			TodoClientTableMap::COL_STATUS => self::StatusOpen,
			...array_fill_keys($ownColumns, $userId),
			...array_fill_keys($colleagueColumns, $colleagueId),
		]);
	}

	private function openUpdatePage(int $todoId): int
	{
		try {
			$this->renderPresenter(self::Presenter, ['action' => 'update', 'id' => $todoId]);
		} catch (BadRequestException $exception) {
			return $exception->getHttpCode();
		}

		return 200;
	}

	/**
	 * Sends the autosave signal to the page of the task $pageTodoId and asks to rename the task $todoId.
	 *
	 * @return array{int, array<string, mixed>|null} HTTP status and the JSON payload; null when the page itself was refused
	 */
	private function autosave(int $pageTodoId, int $todoId): array
	{
		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(
			new UrlScript('https://opatrovatelky.local/'),
			[
				'id' => (string) $todoId,
				'__autosave_context' => 'todo.update',
				'__autosave_field' => 'title',
				'__autosave_value' => 'Changed todo',
			],
			[],
			[Helpers::StrictCookieName => '1'],
			['X-Requested-With' => 'XMLHttpRequest'],
			'POST',
		));
		$httpResponse = $container->getByType(IResponse::class);
		$httpResponse->setCode(IResponse::S200_OK);

		$presenter = $container->getByType(IPresenterFactory::class)->createPresenter(self::Presenter);
		self::assertInstanceOf(Presenter::class, $presenter);
		$presenter->autoCanonicalize = false;

		try {
			$response = $presenter->run(new ApplicationRequest(self::Presenter, 'POST', [
				'action' => 'update',
				'id' => $pageTodoId,
				Presenter::SignalKey => 'autosavePartial',
			]));
		} catch (BadRequestException $exception) {
			return [$exception->getHttpCode(), null];
		}

		self::assertInstanceOf(JsonResponse::class, $response);

		return [$httpResponse->getCode(), (array) $response->getPayload()];
	}

	private function readTitle(int $todoId): string
	{
		$row = $this->getDatabase()->table(TodoClientTableMap::TABLE_NAME)->get($todoId);
		self::assertNotNull($row);

		return (string) $row->{TodoClientTableMap::COL_TITLE};
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');

		parent::tearDown();
	}
}
