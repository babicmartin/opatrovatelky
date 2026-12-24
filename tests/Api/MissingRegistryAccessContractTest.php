<?php declare(strict_types=1);

namespace Tests\Api;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Security\Authorization\MissingRegistryAccessPolicy;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\MissingRegistryTableMap;
use App\Model\Table\UserTableMap;
use DateTimeImmutable;
use Dom\HTMLDocument;
use Nette\Application\BadRequestException;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request as ApplicationRequest;
use Nette\Application\Response;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\UI\Presenter;
use Nette\Http\Helpers;
use Nette\Http\IResponse;
use Nette\Http\Request as HttpRequest;
use Nette\Http\UrlScript;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Clock\ClockInterface;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * Who may change which record of the absence registry through the dialog of the team calendar,
 * and that the old list (disconnected on 2026-11-28) is closed on every way in.
 *
 * Everybody with the module sees all records. A record is changed by its owner while it is open;
 * only a role with Resource::MISSING_MANAGE_ALL (CEO, ADMIN) changes the records of others, hands a record
 * to somebody else, confirms the doctor's paper and changes a closed record (paper handed in, or a start
 * more than MissingRegistryAccessPolicy::LOCK_DAYS days back).
 * The tests send what a signed-in user can send from the browser console.
 *
 * The shared test container runs on the real clock, so the dates are counted from today:
 * openDay() lies in the month after next, where nothing is closed yet.
 */
final class MissingRegistryAccessContractTest extends DatabaseTestCase
{
	use PresenterWorkflowTrait;

	private const string Presenter = 'Admin:MissingRegistry';

	/**
	 * @return iterable<string, array{UserRole}>
	 */
	public static function everyRole(): iterable
	{
		foreach (UserRole::cases() as $role) {
			yield $role->value => [$role];
		}
	}

	/**
	 * The old list was disconnected on 2026-11-28: its address leads to the calendar,
	 * its autosave context is refused and its forms do not exist, for every role.
	 */
	#[DataProvider('everyRole')]
	public function testOldListIsClosedOnEveryWayIn(UserRole $role): void
	{
		$actorId = $this->loginAs($role);
		$recordId = $this->insertRecord($actorId);
		$before = $this->readRecord($recordId);

		$list = $this->send('GET', ['action' => 'default'], ajax: false);
		self::assertInstanceOf(RedirectResponse::class, $list);
		self::assertSame('/missing-registry/calendar', parse_url($list->getUrl(), PHP_URL_PATH));

		[$code, $payload] = $this->autosave($recordId, 'notice', 'hacked');
		self::assertSame(403, $code);
		self::assertFalse($payload['success'] ?? null);

		try {
			$this->send('POST', $this->calendarParams() + [Presenter::SignalKey => 'missingRegistryList-registryForm-' . $recordId . '-submit'], [
				'id' => (string) $recordId,
				'notice' => 'hacked',
				'save' => 'Uložiť',
			], ajax: false);
			self::fail('The form of the old list must not exist.');
		} catch (BadRequestException $exception) {
			self::assertSame(403, $exception->getCode());
		}

		self::assertSame($before, $this->readRecord($recordId));
		self::assertSame(0, $this->countChangeLog());
	}

	public function testOnlyAManagerHasTheDoctorsPaperCheckbox(): void
	{
		$this->loginAs(UserRole::DEALER_JUNIOR);
		$junior = HTMLDocument::createFromString($this->renderPresenter(self::Presenter, $this->calendarParams()), LIBXML_NOERROR, 'UTF-8');
		$this->logout();
		$this->loginAs(UserRole::CEO);
		$ceo = HTMLDocument::createFromString($this->renderPresenter(self::Presenter, $this->calendarParams()), LIBXML_NOERROR, 'UTF-8');

		self::assertNull($junior->querySelector('#frm-missingCalendar-entryForm [name="doctorNoteDelivered"]'));
		self::assertNotNull($ceo->querySelector('#frm-missingCalendar-entryForm [name="doctorNoteDelivered"]'));
		// The browser is told where the closed period ends; the server decides anyway.
		self::assertSame($this->daysAgo(MissingRegistryAccessPolicy::LOCK_DAYS), $junior->querySelector('#frm-missingCalendar-entryForm [name="dateFrom"]')?->getAttribute('min'));
		self::assertNull($ceo->querySelector('#frm-missingCalendar-entryForm [name="dateFrom"]')?->getAttribute('min'));
	}

	public function testUserWithoutTheRightCannotConfirmTheDoctorsPaper(): void
	{
		$actorId = $this->loginAs(UserRole::DEALER_JUNIOR);
		$ownId = $this->insertRecord($actorId, [MissingRegistryTableMap::COL_TYPE_DOVOLENKA => 0, MissingRegistryTableMap::COL_TYPE_PN => 1]);
		$html = $this->renderPresenter(self::Presenter, $this->calendarParams());

		$created = $this->payload($this->send('POST', $this->calendarParams(), $this->readForm($html, 'frm-missingCalendar-entryForm') + [
			'id' => '0',
			'dateFrom' => $this->openDay(2),
			'types' => ['pn'],
			'notice' => '',
			'doctorNoteDelivered' => '1',
			'save' => '1',
		]));
		$updated = $this->payload($this->send('POST', $this->calendarParams(), $this->readForm($html, 'frm-missingCalendar-entryForm') + [
			'id' => (string) $ownId,
			'dateFrom' => $this->openDay(16),
			'dateTo' => $this->openDay(18),
			'types' => ['pn'],
			'notice' => '',
			'doctorNoteDelivered' => '1',
			'save' => '1',
		]));

		self::assertTrue($created['success'] ?? null);
		self::assertTrue($updated['success'] ?? null);
		foreach ($this->getDatabase()->table(MissingRegistryTableMap::TABLE_NAME) as $row) {
			self::assertSame(0, (int) $row->{MissingRegistryTableMap::COL_DOCTOR_NOTE_DELIVERED});
		}
	}

	/**
	 * @return iterable<string, array{string, array<string, mixed>}>
	 */
	public static function closedOwnRecords(): iterable
	{
		yield 'paper handed in, update' => ['entryForm', [MissingRegistryTableMap::COL_DOCTOR_NOTE_DELIVERED => 1]];
		yield 'paper handed in, delete' => ['deleteForm', [MissingRegistryTableMap::COL_DOCTOR_NOTE_DELIVERED => 1]];
		yield 'older than the lock, update' => ['entryForm', ['daysAgo' => MissingRegistryAccessPolicy::LOCK_DAYS + 1]];
		yield 'older than the lock, delete' => ['deleteForm', ['daysAgo' => MissingRegistryAccessPolicy::LOCK_DAYS + 1]];
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	#[DataProvider('closedOwnRecords')]
	public function testClosedRecordIsRefusedToItsOwner(string $formName, array $overrides): void
	{
		$actorId = $this->loginAs(UserRole::DEALER_JUNIOR);
		if (isset($overrides['daysAgo'])) {
			$day = $this->daysAgo((int) $overrides['daysAgo']);
			$overrides = [MissingRegistryTableMap::COL_DATE_FROM => $day, MissingRegistryTableMap::COL_DATE_TO => $day];
		}
		$recordId = $this->insertRecord($actorId, $overrides + [MissingRegistryTableMap::COL_TYPE_DOVOLENKA => 0, MissingRegistryTableMap::COL_TYPE_PN => 1]);
		$before = $this->readRecord($recordId);
		$form = $this->readForm($this->renderPresenter(self::Presenter, $this->calendarParams()), 'frm-missingCalendar-' . $formName);

		try {
			$this->send('POST', $this->calendarParams(), $form + [
				'id' => (string) $recordId,
				'dateFrom' => $this->openDay(2),
				'types' => ['pn'],
				'notice' => 'hacked',
				'save' => '1',
				'delete' => '1',
			]);
			self::fail('The closed record must be refused.');
		} catch (BadRequestException $exception) {
			self::assertSame(403, $exception->getCode());
		}

		self::assertSame($before, $this->readRecord($recordId));
		self::assertSame(0, $this->countChangeLog());
	}

	/**
	 * @return iterable<string, array{int, bool}>
	 */
	public static function startDays(): iterable
	{
		yield 'last open day' => [MissingRegistryAccessPolicy::LOCK_DAYS, true];
		yield 'first closed day' => [MissingRegistryAccessPolicy::LOCK_DAYS + 1, false];
	}

	#[DataProvider('startDays')]
	public function testUserStartsARecordOnlyInsideTheOpenPeriod(int $daysAgo, bool $allowed): void
	{
		$actorId = $this->loginAs(UserRole::DEALER_JUNIOR);
		$openId = $this->insertRecord($actorId);
		$openBefore = $this->readRecord($openId);
		$html = $this->renderPresenter(self::Presenter, $this->calendarParams());
		$values = ['dateFrom' => $this->daysAgo($daysAgo), 'dateTo' => '', 'types' => ['dovolenka'], 'notice' => '', 'save' => '1'];

		$created = $this->payload($this->send('POST', $this->calendarParams(), $this->readForm($html, 'frm-missingCalendar-entryForm') + ['id' => '0'] + $values));
		$moved = $this->payload($this->send('POST', $this->calendarParams(), $this->readForm($html, 'frm-missingCalendar-entryForm') + ['id' => (string) $openId] + $values));

		self::assertSame($allowed, $created['success'] ?? null);
		self::assertSame($allowed, $moved['success'] ?? null);
		self::assertSame($allowed ? 2 : 1, $this->getDatabase()->table(MissingRegistryTableMap::TABLE_NAME)->count('*'));
		if ($allowed) {
			self::assertSame($this->daysAgo($daysAgo), $this->readRecord($openId)[MissingRegistryTableMap::COL_DATE_FROM]);
			return;
		}

		self::assertStringContainsString('iba CEO alebo admin', implode(' | ', $created['errors'] ?? []));
		self::assertStringContainsString('iba CEO alebo admin', implode(' | ', $moved['errors'] ?? []));
		self::assertSame($openBefore, $this->readRecord($openId));
		self::assertSame(0, $this->countChangeLog());
	}

	public function testManagerChangesAClosedRecordAndConfirmsThePaperOnlyWhereItBelongs(): void
	{
		$this->loginAs(UserRole::CEO);
		$otherId = $this->createUser(UserRole::DEALER_JUNIOR, 'other');
		$day = $this->daysAgo(MissingRegistryAccessPolicy::LOCK_DAYS + 10);
		$recordId = $this->insertRecord($otherId, [
			MissingRegistryTableMap::COL_DATE_FROM => $day,
			MissingRegistryTableMap::COL_DATE_TO => $day,
			MissingRegistryTableMap::COL_TYPE_DOVOLENKA => 0,
			MissingRegistryTableMap::COL_TYPE_PN => 1,
		]);
		$html = $this->renderPresenter(self::Presenter, $this->calendarParams());
		$values = ['id' => (string) $recordId, 'userId' => (string) $otherId, 'dateFrom' => $day, 'dateTo' => '', 'notice' => '', 'doctorNoteDelivered' => '1', 'save' => '1'];

		$confirmed = $this->payload($this->send('POST', $this->calendarParams(), $this->readForm($html, 'frm-missingCalendar-entryForm') + ['types' => ['pn']] + $values));

		self::assertTrue($confirmed['success'] ?? null);
		self::assertSame(1, $this->readRecord($recordId)[MissingRegistryTableMap::COL_DOCTOR_NOTE_DELIVERED]);
		self::assertSame(1, $this->countChangeLog());
		$log = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->fetch();
		self::assertStringNotContainsString('doklad od lekára odovzdaný', (string) $log?->{ChangeLogTableMap::COL_OLD_VALUE_LABEL});
		self::assertStringContainsString('doklad od lekára odovzdaný', (string) $log?->{ChangeLogTableMap::COL_NEW_VALUE_LABEL});

		$vacation = $this->payload($this->send('POST', $this->calendarParams(), $this->readForm($html, 'frm-missingCalendar-entryForm') + ['types' => ['dovolenka']] + $values));

		self::assertTrue($vacation['success'] ?? null);
		self::assertSame(0, $this->readRecord($recordId)[MissingRegistryTableMap::COL_DOCTOR_NOTE_DELIVERED]);
		self::assertSame(1, $this->readRecord($recordId)[MissingRegistryTableMap::COL_TYPE_DOVOLENKA]);
	}

	public function testOneDayRecordStoresTheTimeAndTheCalendarShowsIt(): void
	{
		$actorId = $this->loginAs(UserRole::DEALER_JUNIOR);
		$form = $this->readForm($this->renderPresenter(self::Presenter, $this->calendarParams()), 'frm-missingCalendar-entryForm');

		$payload = $this->payload($this->send('POST', $this->calendarParams(), $form + [
			'id' => '0',
			'dateFrom' => $this->openDay(3),
			'dateTo' => $this->openDay(3),
			'timeFrom' => '08:00',
			'timeTo' => '11:30',
			'types' => ['lekar'],
			'notice' => '',
			'save' => '1',
		]));

		self::assertTrue($payload['success'] ?? null);
		$snippet = $payload['snippets']['snippet-missingCalendar-content'] ?? '';
		self::assertStringContainsString('8:00–11:30', $snippet);
		self::assertStringContainsString('3,50', $snippet);
		$row = $this->readRecord($this->singleRecordId());
		self::assertSame($actorId, $row[MissingRegistryTableMap::COL_USER_ID]);
		self::assertSame('08:00', $row[MissingRegistryTableMap::COL_TIME_FROM]);
		self::assertSame('11:30', $row[MissingRegistryTableMap::COL_TIME_TO]);
	}

	public function testCalendarStoresANewRecordForTheUserWhateverPersonIsSent(): void
	{
		$actorId = $this->loginAs(UserRole::DEALER_JUNIOR);
		$otherId = $this->createUser(UserRole::DEALER_JUNIOR, 'other');
		$form = $this->readForm($this->renderPresenter(self::Presenter, $this->calendarParams()), 'frm-missingCalendar-entryForm');

		$response = $this->send('POST', $this->calendarParams(), $form + [
			'id' => '0',
			'userId' => (string) $otherId,
			'dateFrom' => $this->openDay(2),
			'dateTo' => $this->openDay(6),
			'types' => ['dovolenka'],
			'notice' => 'Dovolenka z kalendára',
			'save' => '1',
		]);

		$payload = $this->payload($response);
		self::assertTrue($payload['success'] ?? null);
		self::assertStringContainsString('Dovolenka z kalendára', $payload['snippets']['snippet-missingCalendar-content'] ?? '');
		$row = $this->readRecord($this->singleRecordId());
		self::assertSame($actorId, $row[MissingRegistryTableMap::COL_USER_ID]);
		self::assertSame($this->openDay(2), $row[MissingRegistryTableMap::COL_DATE_FROM]);
		self::assertSame($this->openDay(6), $row[MissingRegistryTableMap::COL_DATE_TO]);
		self::assertSame(1, $row[MissingRegistryTableMap::COL_TYPE_DOVOLENKA]);
		self::assertSame(1, $this->countChangeLog());
	}

	public function testRoleThatManagesAllStoresARecordForAnotherPersonInTheCalendar(): void
	{
		$this->loginAs(UserRole::CEO);
		$otherId = $this->createUser(UserRole::DEALER_JUNIOR, 'other');
		$html = $this->renderPresenter(self::Presenter, $this->calendarParams());
		$form = $this->readForm($html, 'frm-missingCalendar-entryForm');

		$response = $this->send('POST', $this->calendarParams(), $form + [
			'id' => '0',
			'userId' => (string) $otherId,
			'dateFrom' => $this->openDay(7),
			'dateTo' => '',
			'types' => ['sluzba', 'zastup'],
			'notice' => '',
			'save' => '1',
		]);

		self::assertTrue($this->payload($response)['success'] ?? null);
		$row = $this->readRecord($this->singleRecordId());
		self::assertSame($otherId, $row[MissingRegistryTableMap::COL_USER_ID]);
		self::assertSame($this->openDay(7), $row[MissingRegistryTableMap::COL_DATE_TO]);
		self::assertSame(1, $row[MissingRegistryTableMap::COL_TYPE_SLUZBA]);
		self::assertSame(1, $row[MissingRegistryTableMap::COL_TYPE_ZASTUP]);
	}

	/**
	 * Somebody deactivated gets no new absence, but nothing disappears: the old one is still
	 * in the calendar and a manager can change it without handing it to somebody else.
	 */
	public function testInactiveColleagueKeepsTheOldRecordButGetsNoNewOne(): void
	{
		$this->loginAs(UserRole::CEO);
		$inactiveId = $this->createUser(UserRole::DEALER_JUNIOR, 'inactive');
		$neverPresentId = $this->createUser(UserRole::DEALER_JUNIOR, 'unknown');
		$recordId = $this->insertRecord($inactiveId);
		$this->getDatabase()->table(UserTableMap::TABLE_NAME)
			->where(UserTableMap::COL_ID, [$inactiveId, $neverPresentId])
			->update([UserTableMap::COL_ACTIVE => 2]);

		$html = $this->renderPresenter(self::Presenter, $this->calendarParams());
		self::assertStringContainsString('Pôvodná poznámka', $html);
		$select = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->querySelector('#frm-missingCalendar-entryForm [name="userId"]');
		self::assertNotNull($select?->querySelector('option[value="' . $inactiveId . '"]'));
		self::assertNull($select->querySelector('option[value="' . $neverPresentId . '"]'));

		$values = $this->readForm($html, 'frm-missingCalendar-entryForm') + [
			'userId' => (string) $inactiveId,
			'dateFrom' => $this->openDay(20),
			'dateTo' => $this->openDay(21),
			'types' => ['dovolenka'],
			'notice' => 'Zmenená poznámka',
			'save' => '1',
		];
		$refused = $this->payload($this->send('POST', $this->calendarParams(), $values + ['id' => '0']));
		self::assertNotTrue($refused['success'] ?? null);
		self::assertStringContainsString('aktívnemu kolegovi', (string) json_encode($refused, JSON_UNESCAPED_UNICODE));
		self::assertSame($recordId, $this->singleRecordId());

		$changed = $this->payload($this->send('POST', $this->calendarParams(), $values + ['id' => (string) $recordId]));
		self::assertTrue($changed['success'] ?? null);
		$row = $this->readRecord($recordId);
		self::assertSame($inactiveId, $row[MissingRegistryTableMap::COL_USER_ID]);
		self::assertSame($this->openDay(20), $row[MissingRegistryTableMap::COL_DATE_FROM]);
		self::assertSame('Zmenená poznámka', $row[MissingRegistryTableMap::COL_NOTICE]);
	}

	/**
	 * Posted values that must leave the table empty, with a part of the error shown in the dialog.
	 *
	 * @return iterable<string, array{array<string, mixed>, string}>
	 */
	public static function invalidCalendarValues(): iterable
	{
		$valid = ['id' => '0', 'userId' => 'other', 'dateFrom' => '2026-11-02', 'dateTo' => '2026-11-03', 'types' => ['pn'], 'notice' => ''];

		yield 'end before start' => [['dateTo' => '2026-10-30'] + $valid, 'nemôže byť pred'];
		yield 'no type' => [['types' => []] + $valid, 'aspoň jeden typ'];
		yield 'unknown type' => [['types' => ['riaditel']] + $valid, 'aspoň jeden typ'];
		yield 'no start' => [['dateFrom' => ''] + $valid, 'Zadajte dátum'];
		yield 'date that does not exist' => [['dateFrom' => '2026-02-31'] + $valid, 'nie je platný'];
		yield 'range of several years' => [['dateTo' => '2029-11-03'] + $valid, 'najviac'];
		yield 'person that does not exist' => [['userId' => '999999'] + $valid, 'Vyberte'];
		yield 'administrator as the person' => [['userId' => 'admin'] + $valid, 'Vyberte'];
		yield 'record id that is not a number' => [['id' => '1 OR 1=1'] + $valid, 'Neplatný záznam'];
	}

	/**
	 * @param array<string, mixed> $values
	 */
	#[DataProvider('invalidCalendarValues')]
	public function testCalendarRefusesInvalidValues(array $values, string $error): void
	{
		$this->loginAs(UserRole::CEO);
		$otherId = $this->createUser(UserRole::DEALER_JUNIOR, 'other');
		$adminId = $this->createUser(UserRole::ADMIN, 'admin');
		$values['userId'] = match ($values['userId']) {
			'other' => (string) $otherId,
			'admin' => (string) $adminId,
			default => $values['userId'],
		};
		$form = $this->readForm($this->renderPresenter(self::Presenter, $this->calendarParams()), 'frm-missingCalendar-entryForm');

		$payload = $this->payload($this->send('POST', $this->calendarParams(), $form + $values + ['save' => '1']));

		self::assertFalse($payload['success'] ?? null);
		self::assertStringContainsString($error, implode(' | ', $payload['errors'] ?? []));
		self::assertSame(0, $this->getDatabase()->table(MissingRegistryTableMap::TABLE_NAME)->count('*'));
		self::assertSame(0, $this->countChangeLog());
	}

	/**
	 * @return iterable<string, array{string, string, int}>
	 */
	public static function refusedCalendarChanges(): iterable
	{
		yield 'update of a colleague\'s record' => ['entryForm', 'foreign', 403];
		yield 'delete of a colleague\'s record' => ['deleteForm', 'foreign', 403];
		yield 'update of a deleted record' => ['entryForm', 'deleted own', 404];
		yield 'delete of a deleted record' => ['deleteForm', 'deleted own', 404];
		yield 'update of a record that does not exist' => ['entryForm', 'missing', 404];
		yield 'delete of a record that does not exist' => ['deleteForm', 'missing', 404];
	}

	#[DataProvider('refusedCalendarChanges')]
	public function testCalendarRefusesToChangeARecordTheUserMayNotChange(string $formName, string $owner, int $status): void
	{
		$actorId = $this->loginAs(UserRole::DEALER_JUNIOR);
		$otherId = $this->createUser(UserRole::DEALER_JUNIOR, 'other');
		$recordId = match ($owner) {
			'foreign' => $this->insertRecord($otherId),
			'deleted own' => $this->insertRecord($actorId, [MissingRegistryTableMap::COL_DELETED => 1]),
			'missing' => 999999,
			default => self::fail('Unknown owner ' . $owner),
		};
		$before = $owner === 'missing' ? null : $this->readRecord($recordId);
		$form = $this->readForm($this->renderPresenter(self::Presenter, $this->calendarParams()), 'frm-missingCalendar-' . $formName);

		try {
			$this->send('POST', $this->calendarParams(), $form + [
				'id' => (string) $recordId,
				'dateFrom' => $this->openDay(2),
				'dateTo' => $this->openDay(3),
				'types' => ['pn'],
				'notice' => 'hacked',
				'save' => '1',
				'delete' => '1',
			]);
			self::fail('The change must be refused.');
		} catch (BadRequestException $exception) {
			self::assertSame($status, $exception->getCode());
		}

		if ($before !== null) {
			self::assertSame($before, $this->readRecord($recordId));
		}
		self::assertSame(0, $this->countChangeLog());
	}

	public function testOwnerChangesAndDeletesTheOwnRecordInTheCalendar(): void
	{
		$actorId = $this->loginAs(UserRole::DEALER_JUNIOR);
		$recordId = $this->insertRecord($actorId);
		$html = $this->renderPresenter(self::Presenter, $this->calendarParams());

		$updated = $this->payload($this->send('POST', $this->calendarParams(), $this->readForm($html, 'frm-missingCalendar-entryForm') + [
			'id' => (string) $recordId,
			'dateFrom' => $this->openDay(9),
			'dateTo' => $this->openDay(10),
			'types' => ['lekar'],
			'notice' => 'Kontrola',
			'save' => '1',
		]));

		self::assertTrue($updated['success'] ?? null);
		$row = $this->readRecord($recordId);
		self::assertSame($this->openDay(9), $row[MissingRegistryTableMap::COL_DATE_FROM]);
		self::assertSame(1, $row[MissingRegistryTableMap::COL_TYPE_LEKAR]);
		self::assertSame(0, $row[MissingRegistryTableMap::COL_TYPE_DOVOLENKA]);
		self::assertSame('Kontrola', $row[MissingRegistryTableMap::COL_NOTICE]);

		$deleted = $this->payload($this->send('POST', $this->calendarParams(), $this->readForm($html, 'frm-missingCalendar-deleteForm') + [
			'id' => (string) $recordId,
			'delete' => '1',
		]));

		self::assertTrue($deleted['success'] ?? null);
		self::assertSame(1, $this->readRecord($recordId)[MissingRegistryTableMap::COL_DELETED]);
		self::assertSame(2, $this->countChangeLog());
	}

	/**
	 * @return iterable<string, array{bool, string}>
	 */
	public static function untrustedRequests(): iterable
	{
		yield 'cross-site POST' => [false, 'valid'];
		yield 'invalid token' => [true, 'invalid'];
	}

	#[DataProvider('untrustedRequests')]
	public function testCalendarFormIgnoresARequestThatDidNotComeFromItsOwnPage(bool $sameSite, string $token): void
	{
		$this->loginAs(UserRole::DEALER_JUNIOR);
		$form = $this->readForm($this->renderPresenter(self::Presenter, $this->calendarParams()), 'frm-missingCalendar-entryForm');
		if ($token === 'invalid') {
			$form['_token_'] = 'invalid-token';
		}

		try {
			$this->send('POST', $this->calendarParams(), $form + [
				'id' => '0',
				'dateFrom' => $this->openDay(2),
				'types' => ['pn'],
				'notice' => '',
				'save' => '1',
			], sameSite: $sameSite);
		} catch (BadRequestException $exception) {
			self::assertSame(403, $exception->getCode());
		}

		self::assertSame(0, $this->getDatabase()->table(MissingRegistryTableMap::TABLE_NAME)->count('*'));
	}

	public function testGuestChangesNothingAndIsSentToTheLoginPage(): void
	{
		$actorId = $this->loginAs(UserRole::DEALER_JUNIOR);
		$recordId = $this->insertRecord($actorId);
		$html = $this->renderPresenter(self::Presenter, $this->calendarParams());
		$entryForm = $this->readForm($html, 'frm-missingCalendar-entryForm');
		$deleteForm = $this->readForm($html, 'frm-missingCalendar-deleteForm');
		$before = $this->readRecord($recordId);
		$this->logout();

		$requests = [
			'calendar save' => [$this->calendarParams(), $entryForm + ['id' => (string) $recordId, 'dateFrom' => $this->openDay(2), 'types' => ['pn'], 'notice' => 'hacked', 'save' => '1']],
			'calendar delete' => [$this->calendarParams(), $deleteForm + ['id' => (string) $recordId, 'delete' => '1']],
			'day preview' => [$this->calendarParams() + [Presenter::SignalKey => 'missingCalendar-preview', 'missingCalendar-from' => $this->openDay(2)], []],
			'autosave' => [['action' => 'default', Presenter::SignalKey => 'autosavePartial'], [
				'id' => (string) $recordId,
				'__autosave_context' => 'missingRegistry.row',
				'__autosave_field' => 'notice',
				'__autosave_value' => 'hacked',
			]],
		];

		foreach ($requests as $name => [$params, $post]) {
			$payload = $this->payload($this->send($post === [] ? 'GET' : 'POST', $params, $post));

			self::assertArrayNotHasKey('success', $payload, $name);
			self::assertSame('/login/', parse_url((string) ($payload['redirect'] ?? ''), PHP_URL_PATH), $name);
		}

		self::assertSame($before, $this->readRecord($recordId));
		self::assertSame(0, $this->countChangeLog());
	}

	public function testPreviewCountsTheDaysOfARange(): void
	{
		$this->loginAs(UserRole::DEALER_JUNIOR);

		$counted = $this->payload($this->send('GET', $this->calendarParams() + [
			Presenter::SignalKey => 'missingCalendar-preview',
			'missingCalendar-from' => '2026-04-03',
			'missingCalendar-to' => '2026-04-07',
		]));
		$reversed = $this->payload($this->send('GET', $this->calendarParams() + [
			Presenter::SignalKey => 'missingCalendar-preview',
			'missingCalendar-from' => '2026-04-07',
			'missingCalendar-to' => '2026-04-03',
		]));

		self::assertSame([
			'success' => true,
			'calendarDays' => 5,
			'workingDays' => 1,
			'weekendDays' => 2,
			'holidays' => ['Veľký piatok', 'Veľkonočný pondelok'],
		], $counted);
		self::assertSame(['success' => false], $reversed);
		self::assertSame(0, $this->getDatabase()->table(MissingRegistryTableMap::TABLE_NAME)->count('*'));
	}

	/**
	 * @return array{int, array<string, mixed>}
	 */
	private function autosave(int $recordId, string $field, string $value): array
	{
		$response = $this->send('POST', $this->calendarParams() + [Presenter::SignalKey => 'autosavePartial'], [
			'id' => (string) $recordId,
			'__autosave_context' => 'missingRegistry.row',
			'__autosave_field' => $field,
			'__autosave_value' => $value,
			'__autosave_checked' => $value,
		]);

		return [$this->getContainer()->getByType(IResponse::class)->getCode(), $this->payload($response)];
	}

	/**
	 * Runs the presenter with a request as the browser of a signed-in user would send it.
	 *
	 * @param array<string, mixed> $params
	 * @param array<string, mixed> $post
	 */
	private function send(string $method, array $params, array $post = [], bool $ajax = true, bool $sameSite = true): Response
	{
		$headers = ['Sec-Fetch-Site' => $sameSite ? 'same-origin' : 'cross-site'];
		if ($ajax) {
			$headers['X-Requested-With'] = 'XMLHttpRequest';
		}

		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(
			new UrlScript('https://opatrovatelky.local/'),
			$post,
			[],
			$sameSite ? [Helpers::StrictCookieName => '1'] : [],
			$headers,
			$method,
		));
		$container->getByType(IResponse::class)->setCode(IResponse::S200_OK);

		$presenter = $container->getByType(IPresenterFactory::class)->createPresenter(self::Presenter);
		self::assertInstanceOf(Presenter::class, $presenter);
		$presenter->autoCanonicalize = false;

		return $presenter->run(new ApplicationRequest(self::Presenter, $method, $params, $post));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function payload(Response $response): array
	{
		self::assertInstanceOf(JsonResponse::class, $response);

		return json_decode((string) json_encode($response->getPayload()), true, flags: JSON_THROW_ON_ERROR);
	}

	/**
	 * Hidden fields a browser sends with the form: the signal and the CSRF token.
	 *
	 * @return array{_do: string, _token_: string}
	 */
	private function readForm(string $html, string $formId): array
	{
		$form = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->getElementById($formId);
		self::assertNotNull($form, 'Missing form ' . $formId);
		$signal = $form->querySelector('input[name="_do"]')?->getAttribute('value');
		$token = $form->querySelector('input[name="_token_"]')?->getAttribute('value');
		self::assertIsString($signal);
		self::assertIsString($token);
		self::assertNotSame('', $token);

		return ['_do' => $signal, '_token_' => $token];
	}

	private function createUser(UserRole $role, string $name): int
	{
		return TestDatabase::createUser([
			UserTableMap::COL_NAME => ucfirst($name),
			UserTableMap::COL_SECOND_NAME => 'Tester',
			UserTableMap::COL_EMAIL => $name . '.registry@example.test',
			UserTableMap::COL_PERMISSION => $role->getPermissionId(),
		]);
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function insertRecord(int $userId, array $overrides = []): int
	{
		return TestDatabase::insert(MissingRegistryTableMap::TABLE_NAME, $overrides + [
			MissingRegistryTableMap::COL_USER_ID => $userId,
			MissingRegistryTableMap::COL_DATE_FROM => $this->openDay(16),
			MissingRegistryTableMap::COL_DATE_TO => $this->openDay(18),
			MissingRegistryTableMap::COL_TYPE_DOVOLENKA => 1,
			MissingRegistryTableMap::COL_NOTICE => 'Pôvodná poznámka',
			MissingRegistryTableMap::COL_ACTIVE => 1,
			MissingRegistryTableMap::COL_DELETED => 0,
		]);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function readRecord(int $id): array
	{
		$row = $this->getDatabase()->table(MissingRegistryTableMap::TABLE_NAME)->get($id);
		self::assertNotNull($row);

		$values = [];
		foreach ($row->toArray() as $column => $value) {
			$values[$column] = match (true) {
				$value instanceof \DateTimeInterface => $value->format('Y-m-d'),
				$value instanceof \DateInterval => $value->format('%H:%I'),
				default => $value,
			};
		}

		return $values;
	}

	/**
	 * Year and month of openDay().
	 *
	 * @return array{action: string, year: int, month: int}
	 */
	private function calendarParams(): array
	{
		$month = $this->openMonth();

		return ['action' => 'calendar', 'year' => (int) $month->format('Y'), 'month' => (int) $month->format('n')];
	}

	/**
	 * A day of the month after next: open for everybody and inside one calendar page.
	 */
	private function openDay(int $day): string
	{
		$month = $this->openMonth();

		return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $day)->format('Y-m-d');
	}

	private function openMonth(): DateTimeImmutable
	{
		return $this->today()->modify('first day of +2 months');
	}

	private function daysAgo(int $days): string
	{
		return $this->today()->modify('-' . $days . ' days')->format('Y-m-d');
	}

	/**
	 * Today as the application sees it (its clock has its own time zone).
	 */
	private function today(): DateTimeImmutable
	{
		return new DateTimeImmutable($this->getContainer()->getByType(ClockInterface::class)->now()->format('Y-m-d'));
	}

	/**
	 * Id of the only record in the table.
	 */
	private function singleRecordId(): int
	{
		$ids = $this->getDatabase()->table(MissingRegistryTableMap::TABLE_NAME)->fetchPairs(null, MissingRegistryTableMap::COL_ID);
		self::assertCount(1, $ids);

		return (int) reset($ids);
	}

	private function countChangeLog(): int
	{
		return $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*');
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');

		parent::tearDown();
	}
}
