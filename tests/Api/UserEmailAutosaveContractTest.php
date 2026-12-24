<?php declare(strict_types=1);

namespace Tests\Api;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Security\AdminAuthenticator;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\UserTableMap;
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
 * The e-mail is the login name, so two accounts must never share it (SEC-020): the login takes one of them
 * and the owner of the other one cannot sign in. Autosave serves the accounts of others only, the own e-mail
 * is changed with the current password (EmailChangeHttpTest).
 */
final class UserEmailAutosaveContractTest extends DatabaseTestCase
{
	use PresenterWorkflowTrait;

	private const string Presenter = 'Admin:UserManagement';
	private const string ColleagueEmail = 'ceo.colleague@example.test';

	/**
	 * @return iterable<string, array{string, int}>
	 */
	public static function refusedEmails(): iterable
	{
		yield 'e-mail of a colleague' => [self::ColleagueEmail, 1];
		yield 'the same e-mail in capitals' => ['CEO.Colleague@Example.test', 1];
		yield 'the same e-mail with an invisible character' => ["ceo.colleague@exam\u{200B}ple.test", 1];
		yield 'e-mail of a deactivated colleague' => [self::ColleagueEmail, 2];
		yield 'not an e-mail' => ['ceo.colleague', 1];
		yield 'e-mail with a space in front' => [' ' . self::ColleagueEmail, 1];
		yield 'empty' => ['', 1];
	}

	#[DataProvider('refusedEmails')]
	public function testRefusedEmailChangesNothing(string $email, int $colleagueActive): void
	{
		$userId = $this->openAccountOfAnother();
		$colleagueId = $this->createColleague($colleagueActive);
		$before = [$this->readEmail($userId), $this->readEmail($colleagueId)];

		[$status, $payload] = $this->saveEmail($userId, $email);

		self::assertSame(400, $status);
		self::assertFalse($payload['success']);
		self::assertSame($before, [$this->readEmail($userId), $this->readEmail($colleagueId)]);
		self::assertSame(0, $this->countChanges());
	}

	public function testColleagueCanStillSignIn(): void
	{
		$userId = $this->openAccountOfAnother();
		$colleagueId = $this->createColleague(1);

		$this->saveEmail($userId, self::ColleagueEmail);

		$identity = $this->getContainer()->getByType(AdminAuthenticator::class)->authenticate(self::ColleagueEmail, 'secret123!');
		self::assertSame($colleagueId, $identity->getId());
	}

	public function testFreeEmailIsSavedAndLogged(): void
	{
		$userId = $this->openAccountOfAnother();
		$this->createColleague(1);

		self::assertSame([200, ['success' => true]], $this->saveEmail($userId, 'new.address@example.test'));
		self::assertSame('new.address@example.test', $this->readEmail($userId));
		self::assertSame(1, $this->countChanges());
	}

	public function testEmailMayChangeTheCaseOfItsLetters(): void
	{
		$userId = $this->openAccountOfAnother();
		$email = ucfirst($this->readEmail($userId));

		self::assertSame([200, ['success' => true]], $this->saveEmail($userId, $email));
		self::assertSame($email, $this->readEmail($userId));
	}

	/**
	 * @return iterable<string, array{UserRole}>
	 */
	public static function rolesWithAProfile(): iterable
	{
		yield 'without user management' => [UserRole::DEALER_JUNIOR];
		yield 'with user management' => [UserRole::CEO];
	}

	#[DataProvider('rolesWithAProfile')]
	public function testOwnEmailIsNotSavedWithoutTheCurrentPassword(UserRole $role): void
	{
		$userId = $this->loginAs($role);
		$before = $this->readEmail($userId);

		[$status, $payload] = $this->saveEmail($userId, 'new.address@example.test');

		self::assertSame(403, $status);
		self::assertFalse($payload['success']);
		self::assertSame($before, $this->readEmail($userId));
		self::assertSame(0, $this->countChanges());
	}

	private function openAccountOfAnother(): int
	{
		$this->loginAs(UserRole::CEO);

		return TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'employee@example.test',
			UserTableMap::COL_PERMISSION => UserRole::DEALER_JUNIOR->getPermissionId(),
		]);
	}

	/**
	 * @return array{int, array<string, mixed>}
	 */
	private function saveEmail(int $userId, string $email): array
	{
		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(
			new UrlScript('https://opatrovatelky.local/'),
			[
				'id' => (string) $userId,
				'__autosave_context' => 'user.profile',
				'__autosave_field' => 'email',
				'__autosave_value' => $email,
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
		$response = $presenter->run(new ApplicationRequest(self::Presenter, 'POST', [
			'action' => 'update',
			'id' => $userId,
			Presenter::SignalKey => 'autosavePartial',
		]));
		self::assertInstanceOf(JsonResponse::class, $response);

		return [$httpResponse->getCode(), (array) $response->getPayload()];
	}

	private function createColleague(int $active): int
	{
		return TestDatabase::createUser([
			UserTableMap::COL_EMAIL => self::ColleagueEmail,
			UserTableMap::COL_PERMISSION => UserRole::CEO->getPermissionId(),
			UserTableMap::COL_ACTIVE => $active,
		]);
	}

	private function readEmail(int $userId): string
	{
		$row = $this->getDatabase()->table(UserTableMap::TABLE_NAME)->get($userId);
		self::assertNotNull($row);

		return (string) $row->{UserTableMap::COL_EMAIL};
	}

	private function countChanges(): int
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
