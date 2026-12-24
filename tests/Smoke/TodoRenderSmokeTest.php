<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusTodoTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\UserTableMap;
use Dom\Element;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\RedirectResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\DeniedResourcesTrait;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;
use Tests\Support\PHPUnit\QueryCounter;

/**
 * Renders both lists and the detail of tasks with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class TodoRenderSmokeTest extends DatabaseTestCase
{
	use DeniedResourcesTrait;
	use HtmlReader;
	use PresenterWorkflowTrait;
	use QueryCounter;

	private const int Done = 1;
	private const int InProgress = 2;
	private const int Waiting = 7;

	private const string Green = '#198754';
	private const string Blue = '#0274BD';

	private int $userId;

	protected function setUp(): void
	{
		parent::setUp();

		$statuses = $this->getDatabase()->table(StatusTodoTableMap::TABLE_NAME);
		$statuses->get(self::Done)?->update([StatusTodoTableMap::COL_STATUS => 'Vybavená', StatusTodoTableMap::COL_COLOR => self::Green]);
		$statuses->get(self::InProgress)?->update([StatusTodoTableMap::COL_STATUS => 'Spracováva sa', StatusTodoTableMap::COL_COLOR => self::Blue]);
		$statuses->insert(['id' => self::Waiting, StatusTodoTableMap::COL_STATUS => 'Čaká', StatusTodoTableMap::COL_COLOR => null]);

		$this->userId = $this->loginAs(UserRole::CEO);
	}

	protected function tearDown(): void
	{
		$this->logout();

		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{string, int, string, string|null}> action, status of its tasks, label and colour
	 */
	public static function lists(): iterable
	{
		yield 'open' => ['default', self::InProgress, 'Spracováva sa', self::Blue];
		yield 'closed' => ['closed', self::Done, 'Vybavená', self::Green];
	}

	#[DataProvider('lists')]
	public function testListShowsTheNewestTaskFirst(string $action, int $status, string $statusLabel, ?string $statusColor): void
	{
		$familyId = $this->createFamily('Rodinná & syn', 'KN-1');
		$babysitterId = $this->createBabysitter('Opatrovná', 'OP-1');
		$bareId = $this->createTodo([TodoClientTableMap::COL_STATUS => $status, TodoClientTableMap::COL_TITLE => null]);
		$secondWorkerId = $this->createTodo([
			TodoClientTableMap::COL_STATUS => $status,
			TodoClientTableMap::COL_TITLE => 'Iba druhý',
			TodoClientTableMap::COL_BABYSITTER_ID => $babysitterId,
			TodoClientTableMap::COL_TODO_TO_USER_2 => $this->createUser('D3', '#333333'),
		]);
		$deletedFamilyId = $this->createTodo([
			TodoClientTableMap::COL_STATUS => $status,
			TodoClientTableMap::COL_TITLE => 'Zmazaná rodina',
			TodoClientTableMap::COL_FAMILY_ID => $this->createFamily('Zmazaná', 'KN-2', [FamilyTableMap::COL_DELETED => 1]),
			TodoClientTableMap::COL_TODO_TO_USER_1 => $this->createUser('D4', ''),
		]);
		$fullId = $this->createTodo([
			TodoClientTableMap::COL_STATUS => $status,
			TodoClientTableMap::COL_TITLE => 'Zavolať <b>',
			TodoClientTableMap::COL_FAMILY_ID => $familyId,
			TodoClientTableMap::COL_BABYSITTER_ID => $babysitterId,
			TodoClientTableMap::COL_TODO_FROM_USER => $this->createUser('ZA', '#111111'),
			TodoClientTableMap::COL_TODO_TO_USER_1 => $this->createUser('R1', '#222222'),
			TodoClientTableMap::COL_TODO_TO_USER_2 => $this->createUser('R2', 'blue'),
			TodoClientTableMap::COL_TODO_CREATED => '2026-01-05',
			TodoClientTableMap::COL_TODO_DEADLINE => '2026-02-16',
		]);
		$this->createTodo([TodoClientTableMap::COL_STATUS => $status === self::Done ? self::InProgress : self::Done]);

		$document = $this->renderList($action);

		$statusLink = ($action === 'closed' ? '/todo/closed' : '/todo') . '?status=' . $status;
		self::assertSame([
			[
				'Zavolať <b>', 'Rodinná & syn, KN-1', '/family/update/' . $familyId, 'Opatrovná, OP-1', '/babysitter/update/' . $babysitterId,
				['ZA' => '#111111'], 'R1 , R2', ['R1' => '#222222', 'R2' => 'blue'], '5.1.2026', '16.2.2026',
				$statusLabel, $statusColor, $statusLink, '/todo/update/' . $fullId,
			],
			[
				'Zmazaná rodina', 'Zmazaná, KN-2', null, '', null,
				[], 'D4', ['D4' => null], '', '',
				$statusLabel, $statusColor, $statusLink, '/todo/update/' . $deletedFamilyId,
			],
			[
				'Iba druhý', '', null, 'Opatrovná, OP-1', '/babysitter/update/' . $babysitterId,
				[], ', D3', ['D3' => '#333333'], '', '',
				$statusLabel, $statusColor, $statusLink, '/todo/update/' . $secondWorkerId,
			],
			[
				'', '4MS', null, '', null,
				[], '', [], '', '',
				$statusLabel, $statusColor, $statusLink, '/todo/update/' . $bareId,
			],
		], $this->readList($document));
	}

	public function testStatusWithoutAColourOrOutsideTheCodelistIsShown(): void
	{
		$unknownId = $this->createTodo([TodoClientTableMap::COL_STATUS => 0]);
		$this->createTodo([TodoClientTableMap::COL_STATUS => self::Waiting]);

		[$waiting, $unknown] = $this->readList($this->renderList('default'));

		self::assertSame(['Čaká', null, '/todo?status=7'], array_slice($waiting, 10, 3));
		self::assertSame(['', null, '/todo?status=0', '/todo/update/' . $unknownId], array_slice($unknown, 10));
	}

	public function testFilterOfTheStatus(): void
	{
		$doneId = $this->createTodo([TodoClientTableMap::COL_STATUS => self::Done]);
		$unknownId = $this->createTodo([TodoClientTableMap::COL_STATUS => 0]);
		$inProgressId = $this->createTodo([TodoClientTableMap::COL_STATUS => self::InProgress]);
		$waitingId = $this->createTodo([TodoClientTableMap::COL_STATUS => self::Waiting]);

		self::assertSame([$waitingId, $inProgressId, $unknownId], $this->readIds($this->renderList('default')));
		self::assertSame([$inProgressId], $this->readIds($this->renderList('default', ['status' => self::InProgress])));
		// Zero is a status too, not a filter that is not set.
		self::assertSame([$unknownId], $this->readIds($this->renderList('default', ['status' => 0])));
		self::assertSame([], $this->readIds($this->renderList('default', ['status' => self::Done])));

		self::assertSame([$doneId], $this->readIds($this->renderList('closed')));
		self::assertSame([$doneId], $this->readIds($this->renderList('closed', ['status' => self::Done])));
		self::assertSame([], $this->readIds($this->renderList('closed', ['status' => 0])));
		self::assertSame([], $this->readIds($this->renderList('closed', ['status' => self::InProgress, 'page' => 3])));
	}

	public function testOnlyClosedTasksHavePagesAndThePageAfterTheLastOneShowsTheLast(): void
	{
		foreach ([[1, self::Done], [101, self::InProgress]] as [$firstId, $status]) {
			$rows = [];
			foreach (range($firstId, $firstId + 31) as $id) {
				$rows[] = ['id' => $id, TodoClientTableMap::COL_STATUS => $status, TodoClientTableMap::COL_TITLE => 'Úloha ' . $id];
			}
			$this->getDatabase()->table(TodoClientTableMap::TABLE_NAME)->insert($rows);
		}

		$open = $this->renderList('default', ['page' => 2]);
		self::assertSame(range(132, 101), $this->readIds($open));
		self::assertSame([], $this->readPages($open));

		$first = $this->renderList('closed');
		self::assertSame(range(32, 3), $this->readIds($first));
		self::assertSame([['«', null], ['1', null], ['2', '?page=2'], ['»', '?page=2']], $this->readPages($first));
		self::assertCount(30, $this->readIds($this->renderList('closed', ['page' => 0])));

		foreach ([2, 99] as $page) {
			$last = $this->renderList('closed', ['page' => $page, 'status' => self::Done]);
			self::assertSame([2, 1], $this->readIds($last));
			self::assertSame([['«', '?status=1&page=1'], ['1', '?status=1&page=1'], ['2', null], ['»', null]], $this->readPages($last));
		}
		self::assertSame([], $this->readPages($this->renderList('closed', ['status' => 0, 'page' => 2])));
	}

	public function testPagesCountOnlyTheTasksOfTheUser(): void
	{
		$userId = $this->loginAs(UserRole::DEALER);
		$rows = [];
		foreach (range(1, 40) as $id) {
			$rows[] = [
				'id' => $id,
				TodoClientTableMap::COL_STATUS => self::Done,
				TodoClientTableMap::COL_TODO_FROM_USER => $id <= 31 ? $userId : $this->userId,
			];
		}
		$this->getDatabase()->table(TodoClientTableMap::TABLE_NAME)->insert($rows);

		self::assertSame(range(31, 2), $this->readIds($this->renderList('closed')));
		self::assertSame([1], $this->readIds($this->renderList('closed', ['page' => 2])));
		self::assertSame([1], $this->readIds($this->renderList('closed', ['page' => 3])));
	}

	public function testUserWithoutTheRightToViewAllSeesOnlyTheirTasks(): void
	{
		$ceoId = $this->userId;
		$userId = $this->loginAs(UserRole::DEALER);
		foreach (['default' => self::InProgress, 'closed' => self::Done] as $action => $status) {
			$create = fn (int $from, int $to1, int $to2): int => $this->createTodo([
				TodoClientTableMap::COL_STATUS => $status,
				TodoClientTableMap::COL_TODO_FROM_USER => $from,
				TodoClientTableMap::COL_TODO_TO_USER_1 => $to1,
				TodoClientTableMap::COL_TODO_TO_USER_2 => $to2,
			]);
			$own = [$create($userId, $ceoId, 0), $create($ceoId, $userId, 0), $create($ceoId, 0, $userId), $create(0, 0, 0)];
			$foreign = [$create($ceoId, 0, 0), $create(0, $ceoId, 0), $create(0, 0, $ceoId), $create($ceoId, $ceoId, $ceoId)];

			self::assertSame(array_reverse($own), $this->readIds($this->renderList($action)), $action);
			self::assertSame(array_reverse($own), $this->readIds($this->renderList($action, ['status' => $status])), $action . ' with a filter');

			$this->loginAs(UserRole::CEO, $ceoId);
			self::assertSame(array_reverse([...$own, ...$foreign]), $this->readIds($this->renderList($action)), $action . ' of the CEO');
			$this->loginAs(UserRole::DEALER, $userId);
		}
	}

	public function testEmptyListSaysSo(): void
	{
		foreach (['default' => 'Žiadne úlohy.', 'closed' => 'Žiadne uzavreté úlohy.'] as $action => $text) {
			$table = $this->findTable($this->renderList($action));

			self::assertSame($text, $this->text($table->querySelector('tbody')));
			self::assertNull($table->querySelector('thead'));
		}
	}

	public function testDetailFillsItsForm(): void
	{
		// Every field has its own value, so two swapped ones do not go unnoticed.
		$id = $this->createTodo([
			TodoClientTableMap::COL_FAMILY_ID => $this->createFamily('Rodinná & syn', 'KN-1', ['id' => 31]),
			TodoClientTableMap::COL_BABYSITTER_ID => $this->createBabysitter('Opatrovná', 'OP-1', ['id' => 32]),
			TodoClientTableMap::COL_TODO_FROM_USER => $this->createUser('ZA', '#111111', 33),
			TodoClientTableMap::COL_TODO_TO_USER_1 => $this->createUser('R1', '#222222', 34),
			TodoClientTableMap::COL_TODO_TO_USER_2 => $this->createUser('R2', '#333333', 35),
			TodoClientTableMap::COL_TODO_CREATED => '2026-01-05',
			TodoClientTableMap::COL_TODO_DEADLINE => '2026-02-16',
			TodoClientTableMap::COL_TITLE => 'Zavolať & dohodnúť',
			TodoClientTableMap::COL_DESCRIPTION => 'Popis <b>',
			TodoClientTableMap::COL_ANSWER => "Odpoveď\nna dva riadky",
			TodoClientTableMap::COL_STATUS => self::Waiting,
		]);

		$document = $this->renderDetail($id);

		self::assertSame([
			'id' => (string) $id,
			'familyId' => '31',
			'babysitterId' => '32',
			'todoFromUser' => '33',
			'todoToUser1' => '34',
			'todoToUser2' => '35',
			'todoCreated' => '05.01.2026',
			'todoDeadline' => '16.02.2026',
			'status' => (string) self::Waiting,
			'title' => 'Zavolať & dohodnúť',
			'description' => 'Popis <b>',
			'answer' => "Odpoveď\nna dva riadky",
		], $this->readForm($document, 'todoUpdateForm'));
		self::assertSame([
			['Rodina', 'Mária Rodinná & syn KN-1', '/family/update/31'],
			['Opatrovateľka', 'Anna Opatrovná OP-1', '/babysitter/update/32'],
		], $this->readPeople($document));
	}

	public function testDetailWithoutValuesHasEmptyFields(): void
	{
		$id = $this->createTodo([TodoClientTableMap::COL_TITLE => null]);

		$document = $this->renderDetail($id);

		self::assertSame([
			'id' => (string) $id,
			'familyId' => '0',
			'babysitterId' => '0',
			'todoFromUser' => '0',
			'todoToUser1' => '0',
			'todoToUser2' => '0',
			'todoCreated' => '',
			'todoDeadline' => '',
			'status' => '0',
			'title' => '',
			'description' => '',
			'answer' => '',
		], $this->readForm($document, 'todoUpdateForm'));
		self::assertSame([], $this->readPeople($document));
	}

	/**
	 * A deleted family has no page to open; a role without the module of a person sees the plain name.
	 */
	public function testNamesInTheDetailAreLinksOnlyWhenTheyMayBeOpened(): void
	{
		$babysitterId = $this->createBabysitter('Opatrovná', 'OP-1');
		$familyId = $this->createFamily('Rodinná', 'KN-1');
		$deletedFamilyId = $this->createFamily('Zmazaná', 'KN-2', [FamilyTableMap::COL_DELETED => 1]);
		$onlyFamilyId = $this->createTodo([TodoClientTableMap::COL_FAMILY_ID => $familyId]);
		$onlyBabysitterId = $this->createTodo([TodoClientTableMap::COL_BABYSITTER_ID => $babysitterId]);
		$deletedId = $this->createTodo([TodoClientTableMap::COL_FAMILY_ID => $deletedFamilyId]);

		self::assertSame([['Rodina', 'Mária Rodinná KN-1', '/family/update/' . $familyId]], $this->readPeople($this->renderDetail($onlyFamilyId)));
		self::assertSame([['Opatrovateľka', 'Anna Opatrovná OP-1', '/babysitter/update/' . $babysitterId]], $this->readPeople($this->renderDetail($onlyBabysitterId)));
		self::assertSame([['Rodina', 'Mária Zmazaná KN-2', null]], $this->readPeople($this->renderDetail($deletedId)));

		$this->withoutResources(UserRole::CEO, [Resource::FAMILY, Resource::BABYSITTER], function () use ($onlyFamilyId, $onlyBabysitterId): void {
			self::assertSame([['Rodina', 'Mária Rodinná KN-1', null]], $this->readPeople($this->renderDetail($onlyFamilyId)));
			self::assertSame([['Opatrovateľka', 'Anna Opatrovná OP-1', null]], $this->readPeople($this->renderDetail($onlyBabysitterId)));
		});
	}

	public function testRoleWithoutTheModuleOpensNoPageOfTasks(): void
	{
		$id = $this->createTodo();

		$this->withoutResources(UserRole::CEO, [Resource::TODO], function () use ($id): void {
			foreach ([[], ['action' => 'closed'], ['action' => 'update', 'id' => $id]] as $params) {
				$this->assertRefused($params);
			}
		});
	}

	/** A foreign task and a task that does not exist look the same. */
	public function testForeignAndUnknownTaskIsRefused(): void
	{
		$foreignId = $this->createTodo([TodoClientTableMap::COL_TODO_FROM_USER => $this->userId]);
		$this->loginAs(UserRole::DEALER_JUNIOR);

		foreach ([$foreignId, 999999, 0] as $id) {
			$this->assertRefused(['action' => 'update', 'id' => $id]);
		}
	}

	public function testGuestOpensNoPageOfTasks(): void
	{
		$id = $this->createTodo();
		$this->logout();

		foreach ([[], ['action' => 'closed'], ['action' => 'update', 'id' => $id]] as $params) {
			$response = $this->runPresenter('Admin:Todo', $params);

			self::assertInstanceOf(RedirectResponse::class, $response);
			self::assertSame('/login/', parse_url($response->getUrl(), PHP_URL_PATH));
		}
	}

	public function testMoreRowsDoNotNeedMoreQueries(): void
	{
		$createRows = function (): void {
			foreach ([self::Done, self::InProgress] as $status) {
				$this->createTodo([
					TodoClientTableMap::COL_STATUS => $status,
					TodoClientTableMap::COL_FAMILY_ID => $this->createFamily('Rodinná', null),
					TodoClientTableMap::COL_BABYSITTER_ID => $this->createBabysitter('Opatrovná', null),
					TodoClientTableMap::COL_TODO_FROM_USER => $this->userId,
				]);
			}
		};
		$count = fn (): array => array_map(
			fn (string $action): int => $this->countSelects(fn (): Element => $this->renderList($action)),
			['default', 'closed'],
		);

		$createRows();
		// The first rendering also finds out which columns the Explorer needs.
		$count();
		$before = $count();
		$createRows();
		$createRows();

		self::assertSame($before, $count());
		// Counting the pages is the only query the closed ones have on top.
		self::assertSame($before[0] + 1, $before[1]);
		self::assertSame($before[0] - 1, $this->countSelects(fn (): Element => $this->renderList('closed', ['status' => 0])));
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createTodo(array $values = []): int
	{
		return TestDatabase::insert(TodoClientTableMap::TABLE_NAME, $values + [TodoClientTableMap::COL_TITLE => 'Úloha']);
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createFamily(string $surname, ?string $clientNumber, array $values = []): int
	{
		return TestDatabase::createFamily($values + [
			FamilyTableMap::COL_NAME => 'Mária',
			FamilyTableMap::COL_SURNAME => $surname,
			FamilyTableMap::COL_CLIENT_NUMBER => $clientNumber,
		]);
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createBabysitter(string $surname, ?string $clientNumber, array $values = []): int
	{
		return TestDatabase::createBabysitter($values + [
			OpatrovatelkaTableMap::COL_SURNAME => $surname,
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => $clientNumber,
		]);
	}

	private function createUser(string $acronym, string $color, ?int $id = null): int
	{
		return TestDatabase::createUser(($id === null ? [] : ['id' => $id]) + [
			UserTableMap::COL_EMAIL => strtolower($acronym) . '@example.test',
			UserTableMap::COL_ACRONYM => $acronym,
			UserTableMap::COL_COLOR => $color,
		]);
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function assertRefused(array $params): void
	{
		try {
			$this->runPresenter('Admin:Todo', $params);
			self::fail('The page must be refused.');
		} catch (BadRequestException $exception) {
			self::assertSame(403, $exception->getCode());
		}
	}

	/**
	 * @param array<string, int> $params
	 */
	private function renderList(string $action, array $params = []): Element
	{
		return $this->renderDocument('Admin:Todo', ['action' => $action] + $params);
	}

	private function renderDetail(int $id): Element
	{
		return $this->renderDocument('Admin:Todo', ['action' => 'update', 'id' => $id]);
	}

	private function findTable(Element $document): Element
	{
		$tables = array_values(array_filter(
			$this->findAll($document, '.tableone'),
			fn (Element $table): bool => $this->text($table->querySelector('.tableone-title')) === 'Zoznam úloh',
		));
		self::assertCount(1, $tables);

		return $tables[0];
	}

	/**
	 * @return list<int>
	 */
	private function readIds(Element $document): array
	{
		return array_map(
			static fn (Element $button): int => (int) basename((string) $button->getAttribute('href')),
			$this->findAll($this->findTable($document), 'tbody a.btn'),
		);
	}

	/**
	 * @return array<string, string|null> acronym => colour
	 */
	private function readUsers(Element $cell): array
	{
		$users = [];
		foreach ($this->findAll($cell, '.badge') as $badge) {
			$users[$this->text($badge)] = $this->readColor($badge);
		}

		return $users;
	}

	/**
	 * @return list<list<array<string, string|null>|string|null>> title, family and link, babysitter and link, who gave it,
	 *     who works on it as text and with colours, created, deadline, status, its colour and link, link to the task
	 */
	private function readList(Element $document): array
	{
		return array_map(function (Element $row): array {
			[$title, $family, $babysitter, $from, $to, $created, $deadline, $status, $button] = $this->findAll($row, 'td');

			return [
				$this->text($title),
				$this->text($family),
				$this->readLink($family),
				$this->text($babysitter),
				$this->readLink($babysitter),
				$this->readUsers($from),
				$this->text($to),
				$this->readUsers($to),
				$this->text($created),
				$this->text($deadline),
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
				$this->readLink($status),
				$this->readLink($button),
			];
		}, $this->findAll($this->findTable($document), 'tbody tr'));
	}

	/**
	 * @return list<array{string, string, string|null}> label, name and link of the people in the detail
	 */
	private function readPeople(Element $document): array
	{
		return array_map(function (Element $box): array {
			[$label, $name] = $this->findAll($box, '.fw-bold');

			return [$this->text($label), $this->text($name), $this->readLink($name)];
		}, array_values(array_filter(
			$this->findAll($document, 'form#frm-todoUpdateForm .col-4 .mb10'),
			fn (Element $box): bool => $box->querySelector('.fw-bold') !== null,
		)));
	}
}
