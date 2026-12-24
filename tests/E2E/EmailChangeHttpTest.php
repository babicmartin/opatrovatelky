<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\UserTableMap;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\Http\TestWebClient;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * The e-mail is the login name, so a computer left unlocked must not be enough to change it (SEC-020).
 */
final class EmailChangeHttpTest extends DatabaseTestCase
{
	private const string Password = 'Original123!';
	private const string Email = 'owner@example.test';
	private const string ColleagueEmail = 'colleague@example.test';
	private const string NewEmail = 'new.address@example.test';
	private const string FormId = 'frm-userEmailUpdateForm';
	private const string Page = '/user-management/update';

	private int $ownerId;
	private int $colleagueId;

	/** @var list<TestWebClient> */
	private array $browsers = [];


	protected function setUp(): void
	{
		parent::setUp();
		$this->ownerId = $this->createAccount(self::Email, UserRole::CEO);
		$this->colleagueId = $this->createAccount(self::ColleagueEmail, UserRole::DEALER);
	}


	protected function tearDown(): void
	{
		foreach ($this->browsers as $browser) {
			$browser->stop();
		}
		parent::tearDown();
	}


	/** @return iterable<string, array{string, string, string}> */
	public static function refusedChanges(): iterable
	{
		yield 'no password' => [self::NewEmail, '', 'Zadajte aktuálne heslo.'];
		yield 'wrong password' => [self::NewEmail, 'incorrect', 'Aktuálne heslo nie je správne.'];
		yield 'wrong password hides a used e-mail' => [self::ColleagueEmail, 'incorrect', 'Aktuálne heslo nie je správne.'];
		yield 'e-mail of a colleague' => [self::ColleagueEmail, self::Password, 'E-mail nie je platný alebo ho už má iný účet.'];
		yield 'e-mail longer than its column' => [str_repeat('a', 60) . '@' . str_repeat('b', 50) . '.test', self::Password, 'E-mail môže mať najviac 100 znakov.'];
		yield 'no e-mail' => ['', self::Password, 'Zadajte e-mail.'];
	}


	#[DataProvider('refusedChanges')]
	public function testRefusedChangeKeepsTheEmail(string $email, string $password, string $error): void
	{
		$response = $this->login(self::Email)->submitForm(self::Page, self::FormId, ['email' => $email, 'currentPassword' => $password]);

		self::assertSame(200, $response->getStatusCode());
		$form = HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR, 'UTF-8')->getElementById(self::FormId);
		self::assertSame($error, $form?->querySelector('.text-danger')?->textContent);
		self::assertSame([self::Email, self::ColleagueEmail], $this->readEmails());
		self::assertSame(0, $this->countChanges());
	}


	public function testCorrectPasswordChangesTheEmailAndLeavesATrace(): void
	{
		$browser = $this->login(self::Email);

		self::assertSame(303, $browser->submitForm(self::Page, self::FormId, [
			'email' => self::NewEmail,
			'currentPassword' => self::Password,
		])->getStatusCode());

		self::assertSame([self::NewEmail, self::ColleagueEmail], $this->readEmails());
		self::assertSame(1, $this->countChanges());
		$change = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->fetch();
		self::assertNotNull($change);
		self::assertSame('user.profile', $change->{ChangeLogTableMap::COL_CONTEXT});
		self::assertSame($this->ownerId, $change->{ChangeLogTableMap::COL_ENTITY_ID});
		self::assertSame($this->ownerId, $change->{ChangeLogTableMap::COL_USER_ID});
		self::assertSame(self::Email, $change->{ChangeLogTableMap::COL_OLD_VALUE_LABEL});
		self::assertSame(self::NewEmail, $change->{ChangeLogTableMap::COL_NEW_VALUE_LABEL});

		self::assertSame(200, $browser->get(self::Page)->getStatusCode(), 'The owner stays signed in.');
		$other = $this->openBrowser();
		self::assertSame(200, $other->login(self::Email, self::Password)->getStatusCode());
		self::assertSame(303, $other->login(self::NewEmail, self::Password)->getStatusCode());
	}


	/** The administrator of accounts keeps the autosave field, the form with the password belongs to the own account only. */
	public function testFormWorksOnlyForTheOwnAccount(): void
	{
		$browser = $this->login(self::Email);
		$ownPage = $this->parse($browser, self::Page);
		self::assertNull($ownPage->querySelector('#frm-userProfileUpdateForm [name=email]'));
		$token = $ownPage->querySelector('#' . self::FormId . ' [name=_token_]')?->getAttribute('value');
		self::assertNotNull($token);

		$foreignPath = self::Page . '/' . $this->colleagueId;
		$foreignPage = $this->parse($browser, $foreignPath);
		self::assertNull($foreignPage->getElementById(self::FormId));
		self::assertNotNull($foreignPage->querySelector('#frm-userProfileUpdateForm [name=email]'));

		$response = $browser->post($foreignPath, $this->forgedPost($token));

		self::assertSame(403, $response->getStatusCode());
		self::assertSame([self::Email, self::ColleagueEmail], $this->readEmails());
		self::assertSame(0, $this->countChanges());
	}


	public function testRoleWithoutUserManagementCannotReachAForeignAccount(): void
	{
		$browser = $this->login(self::ColleagueEmail);
		$token = $this->parse($browser, self::Page)->querySelector('#' . self::FormId . ' [name=_token_]')?->getAttribute('value');
		self::assertNotNull($token);

		self::assertSame(403, $browser->post(self::Page . '/' . $this->ownerId, $this->forgedPost($token))->getStatusCode());
		self::assertSame([self::Email, self::ColleagueEmail], $this->readEmails());
	}


	public function testGuestIsSentToTheLoginPage(): void
	{
		$response = $this->openBrowser()->post(self::Page . '/' . $this->ownerId, $this->forgedPost('token'));

		self::assertSame(303, $response->getStatusCode());
		self::assertSame('/login/', parse_url($response->getHeaderLine('Location'), PHP_URL_PATH));
		self::assertSame([self::Email, self::ColleagueEmail], $this->readEmails());
	}


	/** @return array<string, string> */
	private function forgedPost(string $token): array
	{
		return [
			'_do' => 'userEmailUpdateForm-submit',
			'_token_' => $token,
			'email' => self::NewEmail,
			'currentPassword' => self::Password,
			'save' => 'Zmeniť e-mail',
		];
	}


	private function parse(TestWebClient $browser, string $path): HTMLDocument
	{
		$response = $browser->get($path);
		self::assertSame(200, $response->getStatusCode());

		return HTMLDocument::createFromString((string) $response->getBody(), LIBXML_NOERROR, 'UTF-8');
	}


	/** @return array{string, string} */
	private function readEmails(): array
	{
		$emails = $this->getDatabase()->table(UserTableMap::TABLE_NAME)->fetchPairs(UserTableMap::COL_ID, UserTableMap::COL_EMAIL);

		return [(string) $emails[$this->ownerId], (string) $emails[$this->colleagueId]];
	}


	private function countChanges(): int
	{
		return $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*');
	}


	private function createAccount(string $email, UserRole $role): int
	{
		return TestDatabase::createUser([
			UserTableMap::COL_EMAIL => $email,
			UserTableMap::COL_PASSWORD => password_hash(self::Password, PASSWORD_BCRYPT, ['cost' => 4]),
			UserTableMap::COL_PERMISSION => $role->getPermissionId(),
		]);
	}


	private function login(string $email): TestWebClient
	{
		$browser = $this->openBrowser();
		self::assertSame(303, $browser->login($email, self::Password)->getStatusCode());

		return $browser;
	}


	private function openBrowser(): TestWebClient
	{
		return $this->browsers[] = new TestWebClient();
	}
}
