<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Security\Authorization\MissingRegistryAccessPolicy;
use App\Model\Table\MissingRegistryTableMap;
use App\Model\Table\UserTableMap;
use Dom\HTMLDocument;
use Nette\Application\BadRequestException;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request as ApplicationRequest;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\UI\Presenter;
use Nette\Http\Request as HttpRequest;
use Nette\Http\UrlScript;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * The team absence calendar really renders (Latte included) and shows the right things to the right role.
 */
final class MissingCalendarSmokeTest extends DatabaseTestCase
{
	use PresenterWorkflowTrait;

	private const string Presenter = 'Admin:MissingRegistry';
	private const array November = ['action' => 'calendar', 'year' => 2026, 'month' => 11];
	/** Far enough ahead that no day is closed yet (MissingRegistryAccessPolicy::LOCK_DAYS). */
	private const array FutureNovember = ['action' => 'calendar', 'year' => 2099, 'month' => 11];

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
	public function testCalendarRendersTheMonthForEveryRole(UserRole $role): void
	{
		$this->loginAs($role);
		$colleagueId = $this->createColleague();
		// Thu 5 Nov - Mon 9 Nov 2026: three working days in November, the weekend is shown but not counted.
		$this->insertRecord($colleagueId, '2026-11-05', '2026-11-09', MissingRegistryTableMap::COL_TYPE_DOVOLENKA, 'Dovolenka <b>pri mori</b>');

		$html = $this->renderPresenter(self::Presenter, self::November);
		$dom = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');

		self::assertStringContainsString('</html>', $html);
		self::assertSame('Tímový kalendár neprítomnosti', trim((string) $dom->querySelector('h1')?->textContent));
		self::assertSame('November 2026', trim((string) $dom->querySelector('.mc-nav-title')?->textContent));
		self::assertCount(30, $dom->querySelectorAll('.mc-sheet tbody tr'));
		self::assertCount(9, $dom->querySelectorAll('.mc-sheet tbody tr.is-weekend'));
		// 1 November 2026 is a Sunday and a day of rest; 17 November is a working day since 2025.
		self::assertCount(1, $dom->querySelectorAll('.mc-sheet tbody tr.is-holiday'));
		self::assertStringContainsString('Jana Kolegyňa', (string) $dom->querySelector('.mc-sheet thead')?->textContent);

		$entries = $dom->querySelectorAll('.mc-entry');
		self::assertCount(5, $entries);
		self::assertCount(2, $dom->querySelectorAll('.mc-entry.is-uncounted'));
		foreach ($entries as $entry) {
			self::assertStringContainsString('Dovolenka', (string) $entry->querySelector('.mc-entry-label')?->textContent);
		}
		self::assertCount(1, $dom->querySelectorAll('.mc-entry-note'));
		self::assertStringContainsString('Dovolenka &lt;b&gt;pri mori&lt;/b&gt;', $html);
		self::assertStringNotContainsString('<b>pri mori</b>', $html);

		$summary = (string) $dom->querySelector('.mc-summary tbody')?->textContent;
		self::assertMatchesRegularExpression('/Jana Kolegyňa.*\b3\b.*november: 3/su', $summary);

		// Only a role that manages all records may change a colleague's record or add one for a colleague.
		$managesAll = in_array($role, [UserRole::CEO, UserRole::ADMIN], true);
		self::assertCount($managesAll ? 5 : 0, $dom->querySelectorAll('button.mc-entry.js-mc-edit'));
		self::assertSame($managesAll, $dom->querySelector('.js-mc-entry-form [name="userId"]') !== null);
		self::assertSame(
			$managesAll,
			$dom->querySelector('.mc-cell[data-user-id="' . $colleagueId . '"] .js-mc-add') !== null,
		);
	}

	/**
	 * Columns are the active people below the administrator by surname, and somebody deactivated only
	 * in a year with a record. The administrator has no column, not even with a record.
	 */
	public function testColumnsArePeopleBelowTheAdministratorAndThoseDeactivatedWithARecord(): void
	{
		$create = static fn (string $surname, array $values = []): int => TestDatabase::createUser($values + [
			UserTableMap::COL_NAME => 'Jana',
			UserTableMap::COL_SECOND_NAME => $surname,
			UserTableMap::COL_EMAIL => $surname . '@example.test',
			UserTableMap::COL_PERMISSION => UserRole::DEALER->getPermissionId(),
		]);
		$lastId = $create('Zelená', [UserTableMap::COL_COLOR => 'red;zoom:9', UserTableMap::COL_IMAGE => null]);
		$leftId = $create('Bývalá', [UserTableMap::COL_ACTIVE => 0, UserTableMap::COL_COLOR => 'blue', UserTableMap::COL_IMAGE => 'jana.jpg']);
		$leftEarlierId = $create('Dávna', [UserTableMap::COL_ACTIVE => 0]);
		$create('Odišla', [UserTableMap::COL_ACTIVE => 0]);
		$adminId = $create('Adminová', [UserTableMap::COL_PERMISSION => UserRole::ADMIN->getPermissionId()]);
		// Another month of the same year is enough, another year is not.
		$this->insertRecord($leftId, '2026-02-03', '2026-02-03', MissingRegistryTableMap::COL_TYPE_DOVOLENKA, '');
		$this->insertRecord($leftEarlierId, '2025-11-04', '2025-11-04', MissingRegistryTableMap::COL_TYPE_DOVOLENKA, '');
		$this->insertRecord($adminId, '2026-11-04', '2026-11-04', MissingRegistryTableMap::COL_TYPE_DOVOLENKA, '');
		$ceoId = $this->loginAs(UserRole::CEO);

		$dom = HTMLDocument::createFromString($this->renderPresenter(self::Presenter, self::November), LIBXML_NOERROR, 'UTF-8');

		$columns = [];
		$cells = $dom->querySelectorAll('.mc-sheet tbody tr:first-child .mc-cell');
		foreach ($dom->querySelectorAll('.mc-sheet .mc-user-col') as $index => $column) {
			$photo = $column->querySelector('img');
			$columns[] = [
				(int) $cells[$index]?->getAttribute('data-user-id'),
				trim((string) $column->querySelector('.mc-user-name')?->textContent),
				$photo?->getAttribute('src'),
				$photo?->getAttribute('style'),
			];
		}
		self::assertSame([
			[$leftId, 'Jana Bývalá', '/img/users/jana.jpg', 'border-color:blue'],
			[$ceoId, 'Test User', '/img/users/empty.jpg', 'border-color:#8A2062'],
			[$lastId, 'Jana Zelená', '/img/users/empty.jpg', 'border-color:#8A2062'],
		], $columns);

		$offered = [];
		foreach ($dom->querySelectorAll('.js-mc-entry-form [name="userId"] option') as $option) {
			$offered[] = trim((string) $option->textContent);
		}
		self::assertSame(['User Test', 'Zelená Jana', 'Bývalá Jana'], array_values(array_diff($offered, ['---', ''])));
	}

	public function testCalendarOfAYearWithoutRecordsShowsTheActivePeople(): void
	{
		$this->loginAs(UserRole::DEALER_JUNIOR);
		$this->createColleague();
		TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'odisla@example.test',
			UserTableMap::COL_PERMISSION => UserRole::DEALER->getPermissionId(),
			UserTableMap::COL_ACTIVE => 0,
		]);

		$dom = HTMLDocument::createFromString($this->renderPresenter(self::Presenter, self::FutureNovember), LIBXML_NOERROR, 'UTF-8');

		$names = [];
		foreach ($dom->querySelectorAll('.mc-sheet .mc-user-name') as $name) {
			$names[] = trim((string) $name->textContent);
		}
		self::assertSame(['Jana Kolegyňa', 'Test User'], $names);
	}

	public function testUserAddsOnlyToTheOwnColumn(): void
	{
		$actorId = $this->loginAs(UserRole::DEALER_JUNIOR);
		$colleagueId = $this->createColleague();
		$this->insertRecord($actorId, '2099-11-10', '2099-11-10', MissingRegistryTableMap::COL_TYPE_LEKAR, '');

		$dom = HTMLDocument::createFromString($this->renderPresenter(self::Presenter, self::FutureNovember), LIBXML_NOERROR, 'UTF-8');

		self::assertCount(30, $dom->querySelectorAll('.mc-cell[data-user-id="' . $actorId . '"] .js-mc-add'));
		self::assertCount(0, $dom->querySelectorAll('.mc-cell[data-user-id="' . $colleagueId . '"] .js-mc-add'));
		self::assertCount(1, $dom->querySelectorAll('button.mc-entry.js-mc-edit'));
	}

	public function testCalendarWithoutParametersShowsTheCurrentMonth(): void
	{
		$this->loginAs(UserRole::DEALER_JUNIOR);

		$dom = HTMLDocument::createFromString($this->renderPresenter(self::Presenter, ['action' => 'calendar']), LIBXML_NOERROR, 'UTF-8');

		self::assertCount((int) date('t'), $dom->querySelectorAll('.mc-sheet tbody tr'));
		self::assertCount(1, $dom->querySelectorAll('.mc-sheet tbody tr.is-today'));
	}

	/**
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function periodsThatDoNotExist(): iterable
	{
		yield 'month 13' => [['year' => 2026, 'month' => 13]];
		yield 'month 0' => [['year' => 2026, 'month' => 0]];
		yield 'year before the supported range' => [['year' => 1999, 'month' => 5]];
		yield 'year after the supported range' => [['year' => 2101, 'month' => 5]];
	}

	/**
	 * @param array<string, mixed> $period
	 */
	#[DataProvider('periodsThatDoNotExist')]
	public function testPeriodThatDoesNotExistIsNotFound(array $period): void
	{
		$this->loginAs(UserRole::ADMIN);

		try {
			$this->runPresenter(self::Presenter, ['action' => 'calendar'] + $period);
			self::fail('The calendar must refuse the period.');
		} catch (BadRequestException $exception) {
			self::assertSame(404, $exception->getCode());
		}
	}

	public function testMonthNavigationThroughFetchReturnsOnlyTheCalendarSnippet(): void
	{
		$this->loginAs(UserRole::DEALER_JUNIOR);
		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(
			new UrlScript('https://opatrovatelky.local/'),
			headers: ['X-Requested-With' => 'XMLHttpRequest'],
			method: 'GET',
		));

		try {
			$presenter = $container->getByType(IPresenterFactory::class)->createPresenter(self::Presenter);
			self::assertInstanceOf(Presenter::class, $presenter);
			$presenter->autoCanonicalize = false;
			$response = $presenter->run(new ApplicationRequest(self::Presenter, 'GET', ['action' => 'calendar', 'year' => 2026, 'month' => 2]));
		} finally {
			$container->removeService('http.request');
		}

		self::assertInstanceOf(JsonResponse::class, $response);
		$payload = (array) $response->getPayload();
		self::assertSame(['snippet-missingCalendar-content'], array_keys((array) ($payload['snippets'] ?? [])));
		$snippet = (string) ((array) $payload['snippets'])['snippet-missingCalendar-content'];
		self::assertStringContainsString('Február 2026', $snippet);
		self::assertStringNotContainsString('<html', $snippet);
	}

	public function testOldListIsGoneAndTheToolbarOpensTheCalendar(): void
	{
		$this->loginAs(UserRole::DEALER_JUNIOR);

		$list = $this->runPresenter(self::Presenter);
		$calendar = HTMLDocument::createFromString($this->renderPresenter(self::Presenter, self::November), LIBXML_NOERROR, 'UTF-8');

		self::assertInstanceOf(RedirectResponse::class, $list);
		self::assertSame('/missing-registry/calendar', parse_url($list->getUrl(), PHP_URL_PATH));
		self::assertSame('/missing-registry/calendar', $calendar->querySelector('.admin-toolbar-icon[aria-label="Evidencia neprítomnosti"]')?->getAttribute('href'));
		self::assertNull($calendar->querySelector('a[href="/missing-registry"]'));
		self::assertStringNotContainsString('Evidencia neprítomnosti – zoznam', (string) $calendar->body?->textContent);
	}

	public function testCalendarShowsTheTimeTheHoursAndTheDoctorsPaper(): void
	{
		$this->loginAs(UserRole::DEALER_JUNIOR);
		$colleagueId = $this->createColleague();
		$this->insertRecord($colleagueId, '2099-11-10', '2099-11-10', MissingRegistryTableMap::COL_TYPE_LEKAR, '', [
			MissingRegistryTableMap::COL_TIME_FROM => '08:00:00',
			MissingRegistryTableMap::COL_TIME_TO => '11:30:00',
			MissingRegistryTableMap::COL_DOCTOR_NOTE_DELIVERED => 1,
		]);
		$this->insertRecord($colleagueId, '2099-11-12', '2099-11-13', MissingRegistryTableMap::COL_TYPE_PN, '');
		$this->insertRecord($colleagueId, '2099-11-16', '2099-11-17', MissingRegistryTableMap::COL_TYPE_DOVOLENKA, '');

		$dom = HTMLDocument::createFromString($this->renderPresenter(self::Presenter, self::FutureNovember), LIBXML_NOERROR, 'UTF-8');

		self::assertSame('8:00–11:30', trim((string) $dom->querySelector('.mc-entry-time')?->textContent));
		self::assertCount(1, $dom->querySelectorAll('.mc-entry-time'));
		// The paper is marked once per record and only for PN, OČR and Lekár.
		self::assertCount(1, $dom->querySelectorAll('.mc-entry-doc.is-delivered'));
		self::assertCount(1, $dom->querySelectorAll('.mc-entry-doc.is-missing'));
		self::assertStringContainsString('doklad od lekára chýba', (string) $dom->querySelector('.mc-entry[data-from="2099-11-12"]')?->getAttribute('title'));

		self::assertStringContainsString('Hodiny', (string) $dom->querySelector('.mc-summary thead')?->textContent);
		$hours = null;
		foreach ($dom->querySelectorAll('.mc-summary tbody tr') as $row) {
			if (str_contains((string) $row->textContent, 'Jana Kolegyňa')) {
				$hours = (string) $row->querySelector('td.mc-hours-col')?->textContent;
			}
		}
		self::assertNotNull($hours);
		self::assertMatchesRegularExpression('/^3,50\s+november: 3,50$/u', trim($hours));
	}

	public function testUserCannotAddOnClosedDaysAndSeesTheOwnClosedRecord(): void
	{
		$actorId = $this->loginAs(UserRole::DEALER_JUNIOR);
		$lockedBefore = $this->getContainer()->getByType(MissingRegistryAccessPolicy::class)->getLockedBefore();
		$closedDay = $lockedBefore->modify('-1 day')->format('Y-m-d');
		$this->insertRecord($actorId, $closedDay, $closedDay, MissingRegistryTableMap::COL_TYPE_DOVOLENKA, '');
		$period = ['action' => 'calendar', 'year' => (int) $lockedBefore->format('Y'), 'month' => (int) $lockedBefore->format('n')];

		$dom = HTMLDocument::createFromString($this->renderPresenter(self::Presenter, $period), LIBXML_NOERROR, 'UTF-8');

		$cells = $dom->querySelectorAll('.mc-cell[data-user-id="' . $actorId . '"]');
		self::assertGreaterThan(0, $cells->length);
		foreach ($cells as $cell) {
			$isOpen = (string) $cell->getAttribute('data-date') >= $lockedBefore->format('Y-m-d');
			self::assertSame($isOpen, $cell->hasAttribute('data-can-add'), (string) $cell->getAttribute('data-date'));
			self::assertSame($isOpen, $cell->querySelector('.js-mc-add') !== null, (string) $cell->getAttribute('data-date'));
		}

		if (str_starts_with($closedDay, $lockedBefore->format('Y-m'))) {
			$entry = $dom->querySelector('.mc-entry[data-from="' . $closedDay . '"]');
			self::assertNotNull($entry);
			self::assertSame('div', strtolower($entry->tagName));
			self::assertStringContainsString('uzavreté, upraviť môže iba CEO alebo admin', (string) $entry->getAttribute('title'));
		}
	}

	private function createColleague(): int
	{
		return TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Jana',
			UserTableMap::COL_SECOND_NAME => 'Kolegyňa',
			UserTableMap::COL_EMAIL => 'jana.kolegyna@example.test',
			UserTableMap::COL_PERMISSION => UserRole::DEALER_JUNIOR->getPermissionId(),
		]);
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function insertRecord(int $userId, string $from, string $to, string $typeColumn, string $notice, array $overrides = []): int
	{
		return TestDatabase::insert(MissingRegistryTableMap::TABLE_NAME, $overrides + [
			MissingRegistryTableMap::COL_USER_ID => $userId,
			MissingRegistryTableMap::COL_DATE_FROM => $from,
			MissingRegistryTableMap::COL_DATE_TO => $to,
			$typeColumn => 1,
			MissingRegistryTableMap::COL_NOTICE => $notice,
			MissingRegistryTableMap::COL_ACTIVE => 1,
			MissingRegistryTableMap::COL_DELETED => 0,
		]);
	}
}
