<?php declare(strict_types=1);

namespace Tests\Api;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\TurnusTableMap;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\ConfirmedFormWorkflowTrait;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * Only the CEO and the administrator see deleted records and may restore them, one record at a time by a sent form.
 */
final class DeletedRecordAccessContractTest extends DatabaseTestCase
{
	use ConfirmedFormWorkflowTrait;

	private const string Presenter = 'Admin:DeletedRecord';

	/** @return array<string, array{UserRole, bool}> */
	public static function roles(): array
	{
		return [
			'junior' => [UserRole::DEALER_JUNIOR, false],
			'manager' => [UserRole::DEALER, false],
			'CEO' => [UserRole::CEO, true],
			'administrator' => [UserRole::ADMIN, true],
		];
	}

	#[DataProvider('roles')]
	public function testOnlyCeoAndAdministratorSeeAndRestoreARecord(UserRole $role, bool $allowed): void
	{
		$id = $this->createDeletedFamily();
		$adminId = $this->loginAs(UserRole::ADMIN);
		// A valid form of somebody who may restore, sent again by the tested role.
		$post = $this->readForm('families', 'restoreFamilyForm', $id);
		$this->logout();
		$userId = $this->loginAs($role, $role === UserRole::ADMIN ? $adminId : null);

		if (!$allowed) {
			$this->assertError(403, fn () => $this->runPresenter(self::Presenter));
			$this->assertError(403, fn () => $this->send('families', $post));
			self::assertTrue($this->isDeleted(FamilyTableMap::TABLE_NAME, $id));
			self::assertSame(0, $this->countChanges());
			return;
		}

		self::assertInstanceOf(RedirectResponse::class, $this->send('families', $this->readForm('families', 'restoreFamilyForm', $id)));
		self::assertFalse($this->isDeleted(FamilyTableMap::TABLE_NAME, $id));
		$this->assertRestoreLogged('family.shortInfo', FamilyTableMap::TABLE_NAME, $id, $userId);
	}

	public function testGuestIsSentToLoginAndRestoresNothing(): void
	{
		$id = $this->createDeletedFamily();
		$this->loginAs(UserRole::CEO);
		$post = $this->readForm('families', 'restoreFamilyForm', $id);
		$this->logout();

		foreach ([$this->runPresenter(self::Presenter), $this->send('families', $post)] as $response) {
			self::assertInstanceOf(RedirectResponse::class, $response);
			self::assertStringEndsWith('/login/', (string) parse_url($response->getUrl(), PHP_URL_PATH));
		}
		self::assertTrue($this->isDeleted(FamilyTableMap::TABLE_NAME, $id));
	}

	public function testTurnusIsRestoredAndLogged(): void
	{
		$userId = $this->loginAs(UserRole::CEO);
		$id = TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => TestDatabase::createFamily(), TurnusTableMap::COL_DELETED => 1]);
		$otherId = TestDatabase::createTurnus([TurnusTableMap::COL_DELETED => 1]);

		self::assertInstanceOf(RedirectResponse::class, $this->send('turnus', $this->readForm('turnus', 'restoreTurnusForm', $id)));

		self::assertFalse($this->isDeleted(TurnusTableMap::TABLE_NAME, $id));
		self::assertTrue($this->isDeleted(TurnusTableMap::TABLE_NAME, $otherId));
		$this->assertRestoreLogged('turnus.update', TurnusTableMap::TABLE_NAME, $id, $userId);
	}

	/** @return array<string, array{int}> */
	public static function missingFamilies(): array
	{
		return ['family that does not exist' => [999_999], 'no family' => [0]];
	}

	#[DataProvider('missingFamilies')]
	public function testTurnusWithoutAFamilyIsRestored(int $familyId): void
	{
		$this->loginAs(UserRole::CEO);
		$id = TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $familyId, TurnusTableMap::COL_DELETED => 1]);

		$this->send('turnus', $this->readForm('turnus', 'restoreTurnusForm', $id));

		self::assertFalse($this->isDeleted(TurnusTableMap::TABLE_NAME, $id));
	}

	public function testTurnusOfADeletedFamilyWaitsForTheFamily(): void
	{
		$this->loginAs(UserRole::CEO);
		$familyId = TestDatabase::createFamily();
		$id = TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $familyId, TurnusTableMap::COL_DELETED => 1]);
		$post = $this->readForm('turnus', 'restoreTurnusForm', $id);
		// The family was deleted after the page had been opened.
		$this->getDatabase()->table(FamilyTableMap::TABLE_NAME)->where('id', $familyId)->update([FamilyTableMap::COL_DELETED => 1]);

		self::assertInstanceOf(RedirectResponse::class, $this->send('turnus', $post));
		self::assertTrue($this->isDeleted(TurnusTableMap::TABLE_NAME, $id));
		self::assertSame(0, $this->countChanges());

		$html = $this->renderPresenter(self::Presenter, ['tab' => 'turnus']);
		self::assertStringContainsString('Najprv obnovte rodinu', $html);
		self::assertStringNotContainsString('frm-restoreTurnusForm-' . $id, $html);

		$this->send('families', $this->readForm('families', 'restoreFamilyForm', $familyId));
		$this->send('turnus', $post);
		self::assertFalse($this->isDeleted(TurnusTableMap::TABLE_NAME, $id));
	}

	public function testRecordThatIsNotDeletedDoesNotExistOrIsOfTheOtherTableIsNotFound(): void
	{
		$this->loginAs(UserRole::CEO);
		$id = $this->createDeletedFamily();
		$livingId = TestDatabase::createFamily();
		$turnusId = 5000;
		TestDatabase::createTurnus([TurnusTableMap::COL_ID => $turnusId, TurnusTableMap::COL_DELETED => 1]);
		$post = $this->readForm('families', 'restoreFamilyForm', $id);

		foreach ([$livingId, 999_999, $turnusId, $id . 'x', '0'] as $sentId) {
			$this->assertError(404, fn () => $this->send('families', ['_do' => 'restoreFamilyForm-' . $sentId . '-submit'] + $post));
		}

		self::assertTrue($this->isDeleted(FamilyTableMap::TABLE_NAME, $id));
		self::assertTrue($this->isDeleted(TurnusTableMap::TABLE_NAME, $turnusId));
		self::assertSame(0, $this->countChanges());

		// A record already restored is no longer there for a second request.
		$this->send('families', $post);
		$this->assertError(404, fn () => $this->send('families', $post));
		self::assertSame(1, $this->countChanges());
	}

	public function testFieldAddedToTheRequestChangesNothingElse(): void
	{
		$this->loginAs(UserRole::CEO);
		$id = $this->createDeletedFamily();
		$otherId = $this->createDeletedFamily();
		$before = $this->getDatabase()->table(FamilyTableMap::TABLE_NAME)->get($id)?->toArray();
		$post = $this->readForm('families', 'restoreFamilyForm', $id);

		$this->send('families', $post + ['id' => (string) $otherId, 'status' => '2', 'user_id' => '7']);

		self::assertTrue($this->isDeleted(FamilyTableMap::TABLE_NAME, $otherId));
		self::assertEquals([FamilyTableMap::COL_DELETED => 0] + (array) $before, $this->getDatabase()->table(FamilyTableMap::TABLE_NAME)->get($id)?->toArray());
	}

	/** @return array<string, array{string}> */
	public static function refusedRequests(): array
	{
		return ['form sent by GET' => ['GET'], 'signal by hand' => ['signal'], 'invalid token' => ['token'], 'other site' => ['cross-site']];
	}

	#[DataProvider('refusedRequests')]
	public function testRequestThatIsNotAConfirmedPostRestoresNothing(string $scenario): void
	{
		$this->loginAs(UserRole::CEO);
		$id = $this->createDeletedFamily();
		$post = $this->readForm('families', 'restoreFamilyForm', $id);
		$params = ['action' => 'default', 'tab' => 'families'];

		match ($scenario) {
			'GET' => self::assertInstanceOf(TextResponse::class, $this->runFormRequest(self::Presenter, 'GET', $params + [Presenter::SignalKey => $post['_do']] + $post)),
			'signal' => $this->assertError(403, fn () => $this->runFormRequest(self::Presenter, 'GET', $params + [Presenter::SignalKey => 'restore', 'id' => $id])),
			'token' => $this->assertError(403, fn () => $this->send('families', ['_token_' => 'invalid'] + $post)),
			'cross-site' => self::assertInstanceOf(RedirectResponse::class, $this->runFormRequest(self::Presenter, 'POST', $params, $post, sameSite: false)),
			default => self::fail('Unknown scenario ' . $scenario),
		};

		self::assertTrue($this->isDeleted(FamilyTableMap::TABLE_NAME, $id));
		self::assertSame(0, $this->countChanges());
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');
		parent::tearDown();
	}

	private function createDeletedFamily(): int
	{
		return TestDatabase::createFamily([FamilyTableMap::COL_DELETED => 1]);
	}

	/** @return array<string, string> */
	private function readForm(string $tab, string $component, int $id): array
	{
		return $this->readConfirmedForm($this->renderPresenter(self::Presenter, ['tab' => $tab]), 'frm-' . $component . '-' . $id, 'restore');
	}

	/** @param array<string, string> $post */
	private function send(string $tab, array $post): \Nette\Application\Response
	{
		return $this->runFormRequest(self::Presenter, 'POST', ['action' => 'default', 'tab' => $tab], $post);
	}

	private function assertError(int $code, callable $request): void
	{
		try {
			$request();
			self::fail('The request must end with ' . $code . '.');
		} catch (BadRequestException $exception) {
			self::assertSame($code, $exception->getCode());
		}
	}

	private function assertRestoreLogged(string $context, string $table, int $id, int $userId): void
	{
		$changes = array_values($this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->fetchAll());
		self::assertCount(1, $changes);
		$change = $changes[0]->toArray();
		self::assertSame($context, $change[ChangeLogTableMap::COL_CONTEXT]);
		self::assertSame($table, $change[ChangeLogTableMap::COL_ENTITY_TABLE]);
		self::assertSame($id, (int) $change[ChangeLogTableMap::COL_ENTITY_ID]);
		self::assertSame('Zmazané', $change[ChangeLogTableMap::COL_OLD_VALUE_LABEL]);
		self::assertSame('Obnovené', $change[ChangeLogTableMap::COL_NEW_VALUE_LABEL]);
		self::assertSame($userId, (int) $change[ChangeLogTableMap::COL_USER_ID]);
		self::assertJsonStringEqualsJsonString('{"action":"updated"}', (string) $change[ChangeLogTableMap::COL_METADATA]);
	}

	private function isDeleted(string $table, int $id): bool
	{
		$row = $this->getDatabase()->table($table)->get($id);
		self::assertNotNull($row);

		return (int) $row->deleted === 1;
	}

	private function countChanges(): int
	{
		return $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*');
	}
}
