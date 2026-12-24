<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\UserTableMap;
use Dom\Element;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\RedirectResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;
use Tests\Support\PHPUnit\QueryCounter;

/**
 * Renders the list of accounts with real rows; the columns of the absence calendar are in MissingCalendarSmokeTest.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class UserRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;
	use QueryCounter;

	private const string Presenter = 'Admin:UserManagement';
	private const string Placeholder = '/img/users/empty.jpg';

	protected function tearDown(): void
	{
		$this->logout();

		parent::tearDown();
	}

	public function testListShowsEveryAccountTheNewestFirst(): void
	{
		$adminId = $this->loginAs(UserRole::ADMIN);
		$ceoId = $this->createUser('Mária', 'Konateľka & syn', UserRole::CEO, [
			UserTableMap::COL_ACRONYM => 'MK',
			UserTableMap::COL_COLOR => 'blue',
			UserTableMap::COL_IMAGE => 'maria.jpg',
		]);
		$inactiveId = $this->createUser('Ján', 'Neaktívny', UserRole::DEALER, [
			UserTableMap::COL_ACRONYM => 'JN',
			UserTableMap::COL_COLOR => 'red;zoom:9',
			UserTableMap::COL_ACTIVE => 0,
		]);
		$bareId = TestDatabase::createUser([
			UserTableMap::COL_NAME => null,
			UserTableMap::COL_SECOND_NAME => null,
			UserTableMap::COL_ACRONYM => null,
			UserTableMap::COL_EMAIL => null,
			UserTableMap::COL_COLOR => null,
			UserTableMap::COL_IMAGE => null,
			// No role has this number, so there is no name to show.
			UserTableMap::COL_PERMISSION => 4,
		]);

		self::assertSame([
			['1.', self::Placeholder, '', '', null, '', 'green', '', '/user-management/update/' . $bareId],
			['2.', self::Placeholder, 'Ján Neaktívny', 'JN', null, 'neaktívny@example.test', 'red', 'Dealer', '/user-management/update/' . $inactiveId],
			['3.', '/img/users/maria.jpg', 'Mária Konateľka & syn', 'MK', 'blue', 'konateľka & syn@example.test', 'green', 'CEO', '/user-management/update/' . $ceoId],
			['4.', self::Placeholder, 'Test User', 'TU', '#8A2062', 'admin.workflow@example.test', 'green', 'Admin', '/user-management/update/' . $adminId],
		], $this->readList($this->renderDocument(self::Presenter)));
	}

	public function testOnlyAnAdministratorOpensTheAccountOfAnAdministrator(): void
	{
		$adminId = $this->createUser('Adam', 'Admin', UserRole::ADMIN);
		$dealerId = $this->createUser('Dana', 'Dealerka', UserRole::DEALER);

		$ceoId = $this->loginAs(UserRole::CEO);
		self::assertSame([
			['Test User', '/user-management/update/' . $ceoId],
			['Dana Dealerka', '/user-management/update/' . $dealerId],
			['Adam Admin', null],
		], $this->readNamesAndLinks());

		$this->logout();
		$this->loginAs(UserRole::ADMIN, $adminId);
		self::assertSame([
			['Test User', '/user-management/update/' . $ceoId],
			['Dana Dealerka', '/user-management/update/' . $dealerId],
			['Adam Admin', '/user-management/update/' . $adminId],
		], $this->readNamesAndLinks());
	}

	/**
	 * @return iterable<string, array{UserRole}>
	 */
	public static function rolesWithoutTheModule(): iterable
	{
		yield 'dealer' => [UserRole::DEALER];
		yield 'junior dealer' => [UserRole::DEALER_JUNIOR];
	}

	#[DataProvider('rolesWithoutTheModule')]
	public function testRoleWithoutTheModuleDoesNotSeeTheList(UserRole $role): void
	{
		$this->loginAs($role);

		try {
			$this->runPresenter(self::Presenter);
			self::fail('The list must be refused.');
		} catch (BadRequestException $exception) {
			self::assertSame(403, $exception->getCode());
		}
	}

	public function testGuestIsSentToTheLogin(): void
	{
		$response = $this->runPresenter(self::Presenter);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame('/login/', parse_url($response->getUrl(), PHP_URL_PATH));
	}

	public function testMoreRowsDoNotNeedMoreQueries(): void
	{
		$this->loginAs(UserRole::ADMIN);
		$count = fn (): int => $this->countSelects(fn (): Element => $this->renderDocument(self::Presenter));

		// The first rendering also finds out which columns the Explorer needs.
		$count();
		$before = $count();
		$this->createUser('Jana', 'Prvá', UserRole::DEALER);
		$this->createUser('Jana', 'Druhá', UserRole::CEO);

		self::assertSame($before, $count());
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createUser(string $name, string $surname, UserRole $role, array $values = []): int
	{
		return TestDatabase::createUser($values + [
			UserTableMap::COL_NAME => $name,
			UserTableMap::COL_SECOND_NAME => $surname,
			UserTableMap::COL_EMAIL => mb_strtolower($surname) . '@example.test',
			UserTableMap::COL_PERMISSION => $role->getPermissionId(),
		]);
	}

	/**
	 * @return list<array{string|null, string|null}> name and the link to the account
	 */
	private function readNamesAndLinks(): array
	{
		return array_map(
			static fn (array $row): array => [$row[2], $row[8]],
			$this->readList($this->renderDocument(self::Presenter)),
		);
	}

	/**
	 * @return list<list<string|null>> number, photo, name, acronym and its colour, e-mail, colour of the mark
	 *     for an active account, role, link to the account
	 */
	private function readList(Element $document): array
	{
		return array_map(function (Element $row): array {
			[$number, $photo, $name, $acronym, $email, $active, $role, $button] = $this->findAll($row, 'td');

			return [
				$this->text($number),
				$photo->querySelector('img')?->getAttribute('src'),
				$this->text($name),
				$this->text($acronym),
				$this->readColor($acronym->querySelector('.badge')),
				$this->text($email),
				$this->readColor($active->querySelector('div')),
				$this->text($role),
				$this->readLink($button),
			];
		}, $this->findAll($document, '.divone tbody tr'));
	}
}
