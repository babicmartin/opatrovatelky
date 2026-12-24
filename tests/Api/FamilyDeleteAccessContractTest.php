<?php declare(strict_types=1);

namespace Tests\Api;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\TurnusTableMap;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\RedirectResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\ConfirmedFormWorkflowTrait;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * Every role with families may open and edit one, only the CEO and the administrator may delete it.
 * The form itself (GET, token, cross-site, guest) is covered by AdminDeleteFormRegressionTest.
 */
final class FamilyDeleteAccessContractTest extends DatabaseTestCase
{
	use ConfirmedFormWorkflowTrait;

	private const string Presenter = 'Admin:Family';
	private const string FormId = 'frm-deleteFamilyForm';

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
	public function testOnlyCeoAndAdministratorDeleteAFamily(UserRole $role, bool $allowed): void
	{
		$id = TestDatabase::createFamily();
		$params = ['action' => 'update', 'id' => $id];
		$adminId = $this->loginAs(UserRole::ADMIN);
		// A valid form of somebody who may delete, sent again by the tested role.
		$post = $this->readDeleteForm($this->renderPresenter(self::Presenter, $params), self::FormId);
		$this->logout();
		$this->loginAs($role, $role === UserRole::ADMIN ? $adminId : null);

		$html = $this->renderPresenter(self::Presenter, $params);
		self::assertStringContainsString('frm-familyShortInfoForm', $html);
		self::assertSame($allowed, str_contains($html, self::FormId));

		if ($allowed) {
			$post = $this->readDeleteForm($html, self::FormId);
			self::assertInstanceOf(RedirectResponse::class, $this->runFormRequest(self::Presenter, 'POST', $params, $post));
		} else {
			try {
				$this->runFormRequest(self::Presenter, 'POST', $params, $post);
				self::fail('The role must not delete a family.');
			} catch (BadRequestException $exception) {
				self::assertSame(403, $exception->getCode());
				self::assertSame('Prístup zamietnutý', $exception->getMessage());
			}
		}

		self::assertSame($allowed, $this->isDeleted($id));
		self::assertSame($allowed ? 1 : 0, $this->countChanges());
	}

	public function testOnlyTheOpenedFamilyIsDeleted(): void
	{
		$this->loginAs(UserRole::CEO);
		$id = TestDatabase::createFamily();
		$otherId = TestDatabase::createFamily();
		$params = ['action' => 'update', 'id' => $id];
		$post = $this->readDeleteForm($this->renderPresenter(self::Presenter, $params), self::FormId);

		$this->runFormRequest(self::Presenter, 'POST', $params + ['familyId' => $otherId], $post + ['familyId' => (string) $otherId, 'id' => (string) $otherId]);

		self::assertTrue($this->isDeleted($id));
		self::assertFalse($this->isDeleted($otherId));
	}

	public function testMissingFamilyIsNotFoundAndLeavesNoTrace(): void
	{
		$this->loginAs(UserRole::CEO);
		$params = ['action' => 'update', 'id' => TestDatabase::createFamily()];
		$post = $this->readDeleteForm($this->renderPresenter(self::Presenter, $params), self::FormId);

		try {
			$this->runFormRequest(self::Presenter, 'POST', ['id' => 999_999] + $params, $post);
			self::fail('A missing family must not be found.');
		} catch (BadRequestException $exception) {
			self::assertSame(404, $exception->getCode());
		}

		self::assertSame(0, $this->countChanges());
	}

	/** @return array<string, array{?string}> */
	public static function turnusStarts(): array
	{
		return [
			'with a start date' => ['2026-06-01'],
			'without a start date' => [null],
		];
	}

	#[DataProvider('turnusStarts')]
	public function testFamilyWithATurnusStays(?string $dateFrom): void
	{
		$this->loginAs(UserRole::CEO);
		$id = TestDatabase::createFamily();
		$params = ['action' => 'update', 'id' => $id];
		$post = $this->readDeleteForm($this->renderPresenter(self::Presenter, $params), self::FormId);
		// The turnus was added after the page had been opened.
		TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $id, TurnusTableMap::COL_DATE_FROM => $dateFrom]);

		self::assertInstanceOf(RedirectResponse::class, $this->runFormRequest(self::Presenter, 'POST', $params, $post));
		self::assertFalse($this->isDeleted($id));
		self::assertSame(0, $this->countChanges());
		self::assertStringNotContainsString(self::FormId, $this->renderPresenter(self::Presenter, $params));
	}

	public function testDeletedTurnusDoesNotKeepTheFamily(): void
	{
		$this->loginAs(UserRole::CEO);
		$id = TestDatabase::createFamily();
		TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $id, TurnusTableMap::COL_DELETED => 1]);
		$params = ['action' => 'update', 'id' => $id];
		$post = $this->readDeleteForm($this->renderPresenter(self::Presenter, $params), self::FormId);

		self::assertInstanceOf(RedirectResponse::class, $this->runFormRequest(self::Presenter, 'POST', $params, $post));
		self::assertTrue($this->isDeleted($id));
		self::assertSame(1, $this->countChanges());
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');
		parent::tearDown();
	}

	private function isDeleted(int $familyId): bool
	{
		$family = $this->getDatabase()->table(FamilyTableMap::TABLE_NAME)->get($familyId);
		self::assertNotNull($family);

		return (int) $family->{FamilyTableMap::COL_DELETED} === 1;
	}

	private function countChanges(): int
	{
		return $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*');
	}
}
