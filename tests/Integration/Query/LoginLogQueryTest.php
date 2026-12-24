<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Audit\LoginLogRow;
use App\Model\Enum\Audit\LoginEvent;
use App\Model\Query\Audit\AuditUserQuery;
use App\Model\Query\Audit\LoginLogFilter;
use App\Model\Query\Audit\LoginLogQuery;
use App\Model\Query\PageRequest;
use App\Model\Table\SecurityAuditLogTableMap;
use App\Model\Table\UserTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\QueryCounter;

final class LoginLogQueryTest extends DatabaseTestCase
{
	use QueryCounter;

	private int $annaId;
	private int $borisId;
	private int $successId;
	private int $failedId;
	private int $blockedId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->annaId = TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Anna',
			UserTableMap::COL_SECOND_NAME => 'Auditova',
			UserTableMap::COL_EMAIL => 'anna.auditova@example.test',
		]);
		$this->borisId = TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Boris',
			UserTableMap::COL_SECOND_NAME => 'Bezpecny',
			UserTableMap::COL_ACRONYM => 'BB',
			UserTableMap::COL_EMAIL => 'boris.bezpecny@example.test',
		]);
		$unusedId = TestDatabase::createUser([UserTableMap::COL_NAME => 'No', UserTableMap::COL_SECOND_NAME => 'Login']);

		$this->successId = $this->insertEvent('login_success', $this->annaId, 'anna.auditova@example.test', '10.0.0.11', 'Chrome Agent', '2026-06-01 08:00:00');
		$this->failedId = $this->insertEvent('login_failed', null, 'guest@example.test', '10.0.0.22', 'Firefox Agent', '2026-06-02 00:00:00');
		$this->blockedId = $this->insertEvent('login_blocked', $this->borisId, null, '192.168.10.33', 'Edge Agent', '2026-06-03 23:59:59');
		$this->insertEvent('password_reset', $unusedId, 'no.login@example.test', '10.0.0.44', 'Chrome Agent', '2026-06-02 11:00:00');
	}

	public function testFindReturnsOnlyLoginEventsTheNewestFirst(): void
	{
		$result = $this->query()->find(new LoginLogFilter(), new PageRequest(1, 10));

		self::assertSame(3, $result->totalCount);
		self::assertEquals([
			new LoginLogRow($this->blockedId, new DateTimeImmutable('2026-06-03 23:59:59'), LoginEvent::BLOCKED, 'Boris Bezpecny', '', '192.168.10.33', 'Edge Agent'),
			new LoginLogRow($this->failedId, new DateTimeImmutable('2026-06-02 00:00:00'), LoginEvent::FAILED, 'guest@example.test', 'guest@example.test', '10.0.0.22', 'Firefox Agent'),
			new LoginLogRow($this->successId, new DateTimeImmutable('2026-06-01 08:00:00'), LoginEvent::SUCCESS, 'Anna Auditova', 'anna.auditova@example.test', '10.0.0.11', 'Chrome Agent'),
		], $result->items);
	}

	public function testPagePastTheEndShowsTheLastOne(): void
	{
		$first = $this->query()->find(new LoginLogFilter(), new PageRequest(1, 2));
		$last = $this->query()->find(new LoginLogFilter(), new PageRequest(99, 2));

		self::assertSame([$this->blockedId, $this->failedId], array_column($first->items, 'id'));
		self::assertSame([$this->successId], array_column($last->items, 'id'));
		self::assertSame(3, $last->totalCount);
	}

	public function testEachFilterKeepsOnlyTheMatchingEvents(): void
	{
		$day = new DateTimeImmutable('2026-06-02');
		foreach ([
			'event' => [new LoginLogFilter(event: LoginEvent::SUCCESS), [$this->successId]],
			'user' => [new LoginLogFilter(userId: $this->borisId), [$this->blockedId]],
			'one day' => [new LoginLogFilter(dateFrom: $day, dateTo: $day), [$this->failedId]],
			'from' => [new LoginLogFilter(dateFrom: $day), [$this->blockedId, $this->failedId]],
			'to' => [new LoginLogFilter(dateTo: new DateTimeImmutable('2026-06-03')), [$this->blockedId, $this->failedId, $this->successId]],
			'ip' => [new LoginLogFilter(ipAddress: '192.168'), [$this->blockedId]],
			'browser' => [new LoginLogFilter(text: 'Firefox'), [$this->failedId]],
			'e-mail' => [new LoginLogFilter(text: 'guest@'), [$this->failedId]],
			'ip as text' => [new LoginLogFilter(text: '0.0.11'), [$this->successId]],
			'name' => [new LoginLogFilter(text: 'Boris'), [$this->blockedId]],
			'surname' => [new LoginLogFilter(text: 'Auditova'), [$this->successId]],
			'e-mail of the account' => [new LoginLogFilter(text: 'boris.bezpecny@'), [$this->blockedId]],
			'acronym' => [new LoginLogFilter(text: 'BB'), [$this->blockedId]],
			'together' => [new LoginLogFilter(LoginEvent::SUCCESS, $this->annaId, dateTo: $day, ipAddress: '10.', text: 'Chrome'), [$this->successId]],
			'nothing in common' => [new LoginLogFilter(LoginEvent::SUCCESS, $this->borisId), []],
		] as $name => [$filter, $expected]) {
			$result = $this->query()->find($filter, new PageRequest(1, 10));
			self::assertSame($expected, array_column($result->items, 'id'), $name);
			self::assertSame(count($expected), $result->totalCount, $name);
		}

		self::assertSame(2, $this->countSelects(fn () => $this->query()->find(new LoginLogFilter(), new PageRequest(1, 10))));
	}

	public function testFilterOffersOnlyUsersWithALoginEvent(): void
	{
		self::assertSame(
			[$this->annaId => 'Anna Auditova', $this->borisId => 'Boris Bezpecny'],
			$this->getContainer()->getByType(AuditUserQuery::class)->findLoginUsers(),
		);
	}

	private function insertEvent(string $type, ?int $userId, ?string $email, string $ip, string $agent, string $createdAt): int
	{
		return TestDatabase::insert(SecurityAuditLogTableMap::TABLE_NAME, [
			SecurityAuditLogTableMap::COL_EVENT_TYPE => $type,
			SecurityAuditLogTableMap::COL_USER_ID => $userId,
			SecurityAuditLogTableMap::COL_EMAIL => $email,
			SecurityAuditLogTableMap::COL_IP_ADDRESS => $ip,
			SecurityAuditLogTableMap::COL_USER_AGENT => $agent,
			SecurityAuditLogTableMap::COL_CREATED_AT => $createdAt,
		]);
	}

	private function query(): LoginLogQuery
	{
		return $this->getContainer()->getByType(LoginLogQuery::class);
	}
}
