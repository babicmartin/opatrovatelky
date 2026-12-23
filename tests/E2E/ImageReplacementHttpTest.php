<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\DataProvider\Directory\DirectoryProvider;
use App\Model\DataProvider\Directory\StorageDirProvider;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\UserTableMap;
use GuzzleHttp\Psr7\Utils;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\StreamInterface;
use Tests\Support\Database\TestDatabase;
use Tests\Support\Http\TestWebClient;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * Replacing the photo of a babysitter, the photo of a user and the flag of a country: a mistake must be reversible,
 * the change must leave a trace and nobody may replace an image they may not edit.
 */
final class ImageReplacementHttpTest extends DatabaseTestCase
{
	private const string Png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	private TestWebClient $web;
	private int $userId;
	private string $root;
	private string $replacedImages;

	/** @var list<string> names of files the test may create in the real image folders */
	private array $filePatterns = [];


	protected function setUp(): void
	{
		parent::setUp();
		$this->root = $this->getContainer()->getByType(DirectoryProvider::class)->getRootDir();
		$this->replacedImages = $this->getContainer()->getByType(StorageDirProvider::class)->getReplacedImages();
		self::assertStringStartsWith('temp/test/', $this->replacedImages);
		$this->userId = TestDatabase::createUser();
		$this->web = new TestWebClient(uploadLimitMiB: 12);
		self::assertSame(303, $this->web->login('test.user@example.test', 'secret123!')->getStatusCode());
	}


	protected function tearDown(): void
	{
		if (isset($this->web)) {
			$this->web->stop();
		}
		$folders = array_filter([
			$this->root . '/www/img/opatrovatelka', $this->root . '/www/img/users', $this->root . '/www/img/country',
			...glob($this->root . '/' . $this->replacedImages . '/*', GLOB_ONLYDIR) ?: [],
		], is_dir(...));
		if ($this->filePatterns !== []) {
			foreach (Finder::findFiles($this->filePatterns)->in(array_values($folders))->collect() as $file) {
				FileSystem::delete($file->getPathname());
			}
		}
		parent::tearDown();
	}


	/** @return array<string, array{string, string, string, string, string}> page, tab, form, table, folder of the current image */
	public static function imageForms(): array
	{
		return [
			'babysitter' => ['babysitter', '?tab=info', 'babysitterImageForm', OpatrovatelkaTableMap::TABLE_NAME, 'opatrovatelka'],
			'user' => ['user-management', '', 'userImageUpdateForm', UserTableMap::TABLE_NAME, 'users'],
			'country' => ['country', '', 'countryImageUpdateForm', CountryTableMap::TABLE_NAME, 'country'],
		];
	}


	#[DataProvider('imageForms')]
	public function testPreviousImageIsSetAsideAndTheChangeIsLogged(string $page, string $tab, string $form, string $table, string $oldFolder): void
	{
		[$id, $oldName] = $this->createRecord($page, $oldFolder);

		$response = $this->web->submitUpload("/$page/update/$id$tab", 'frm-' . $form, 'new photo.PNG', $this->png());

		self::assertSame(303, $response->getStatusCode());
		$newName = $this->imageOf($table, $id);
		$newFolder = $page === 'country' ? 'country' : 'users';
		self::assertMatchesRegularExpression('~^(babysitter|user|country)-' . $id . '-[0-9a-z]{10}\.png$~D', $newName);
		self::assertFileExists("$this->root/www/img/$newFolder/$newName");
		self::assertFileDoesNotExist("$this->root/www/img/$oldFolder/$oldName");
		self::assertStringEqualsFile("$this->root/$this->replacedImages/$oldFolder/$oldName", 'previous image');

		$log = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME);
		self::assertSame(1, $log->count('*'));
		$row = $log->fetch();
		self::assertNotNull($row);
		self::assertSame(strtok($newName, '-') . '.image', $row[ChangeLogTableMap::COL_CONTEXT]);
		self::assertSame($table, $row[ChangeLogTableMap::COL_ENTITY_TABLE]);
		self::assertSame($id, (int) $row[ChangeLogTableMap::COL_ENTITY_ID]);
		self::assertSame($oldName, $row[ChangeLogTableMap::COL_OLD_VALUE_LABEL]);
		self::assertSame($newName, $row[ChangeLogTableMap::COL_NEW_VALUE_LABEL]);
		self::assertSame($this->userId, (int) $row[ChangeLogTableMap::COL_USER_ID]);
	}


	#[DataProvider('imageForms')]
	public function testRefusedFileChangesNothing(string $page, string $tab, string $form, string $table, string $oldFolder): void
	{
		[$id, $oldName] = $this->createRecord($page, $oldFolder);

		foreach ([
			['large.png', $this->png(10 * 1024 * 1024 + 1), 'Obrázok môže mať najviac 10 MB.'],
			['photo.png', Utils::streamFor('Plain text content'), 'Iba obrázky typu .png, .jpg'],
			['photo.php', $this->png(), 'Iba obrázky typu .png, .jpg'],
		] as [$fileName, $contents, $message]) {
			$response = $this->web->submitUpload("/$page/update/$id$tab", 'frm-' . $form, $fileName, $contents);
			self::assertSame(200, $response->getStatusCode(), $fileName);
			self::assertStringContainsString($message, (string) $response->getBody(), $fileName);
			$this->assertUnchanged($table, $id, $oldFolder, $oldName);
		}
	}


	#[DataProvider('imageForms')]
	public function testGuestCannotReplaceAnImage(string $page, string $tab, string $form, string $table, string $oldFolder): void
	{
		[$id, $oldName] = $this->createRecord($page, $oldFolder);
		$this->web->stop();
		$this->web = new TestWebClient;

		$response = $this->web->postUpload("/$page/update/$id$tab", ['_do' => $form . '-submit', 'save' => ''], 'image', 'photo.png', $this->png());

		self::assertContains($response->getStatusCode(), [302, 303, 403]);
		$this->assertUnchanged($table, $id, $oldFolder, $oldName);
	}


	/** @return array<string, array{string, string, string, string}> every role may edit a babysitter, so only the other two have a role without the right */
	public static function formsWithARight(): array
	{
		return array_map(
			static fn (array $form): array => [$form[0], $form[2], $form[3], $form[4]],
			array_diff_key(self::imageForms(), ['babysitter' => true]),
		);
	}


	#[DataProvider('formsWithARight')]
	public function testRoleWithoutTheRightCannotReplaceAnImage(string $page, string $form, string $table, string $oldFolder): void
	{
		[$id, $oldName] = $this->createRecord($page, $oldFolder);
		TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'dealer@example.test',
			UserTableMap::COL_PERMISSION => UserRole::DEALER->getPermissionId(),
		]);
		$this->web->stop();
		$this->web = new TestWebClient;
		self::assertSame(303, $this->web->login('dealer@example.test', 'secret123!')->getStatusCode());

		$response = $this->web->postUpload("/$page/update/$id", ['_do' => $form . '-submit', 'save' => ''], 'image', 'photo.png', $this->png());

		self::assertSame(403, $response->getStatusCode());
		$this->assertUnchanged($table, $id, $oldFolder, $oldName);
	}


	public function testPhotoNeedsAnExistingBabysitter(): void
	{
		[$deletedId, $oldName] = $this->createRecord('babysitter', 'opatrovatelka');
		$this->getDatabase()->table(OpatrovatelkaTableMap::TABLE_NAME)->wherePrimary($deletedId)->update([OpatrovatelkaTableMap::COL_ACTIVE => 0]);
		$this->filePatterns[] = 'babysitter-0-*';

		foreach (['/babysitter/', "/babysitter/update/$deletedId?tab=info"] as $address) {
			$response = $this->web->postUpload($address, ['_do' => 'babysitterImageForm-submit', 'save' => ''], 'image', 'photo.png', $this->png());
			self::assertSame(404, $response->getStatusCode(), $address);
		}

		$this->assertUnchanged(OpatrovatelkaTableMap::TABLE_NAME, $deletedId, 'opatrovatelka', $oldName);
		self::assertSame([], glob($this->root . '/www/img/users/babysitter-0-*'));
	}


	/** @return array{int, string} ID and the name of the current image */
	private function createRecord(string $page, string $folder): array
	{
		$name = 'replace-test-' . bin2hex(random_bytes(6)) . '.png';
		$values = ['id' => random_int(1_000_000, 1_000_000_000), 'image' => $name];
		$id = match ($page) {
			'babysitter' => TestDatabase::createBabysitter($values),
			'user-management' => TestDatabase::createUser($values + [UserTableMap::COL_EMAIL => 'replaced.photo@example.test']),
			'country' => TestDatabase::createCountry($values),
			default => self::fail('Unknown page ' . $page),
		};
		$this->filePatterns = [$name, "babysitter-$id-*", "user-$id-*", "country-$id-*"];
		FileSystem::write("$this->root/www/img/$folder/$name", 'previous image');

		return [$id, $name];
	}


	private function assertUnchanged(string $table, int $id, string $folder, string $name): void
	{
		self::assertSame($name, $this->imageOf($table, $id));
		self::assertStringEqualsFile("$this->root/www/img/$folder/$name", 'previous image');
		self::assertFileDoesNotExist("$this->root/$this->replacedImages/$folder/$name");
		foreach (['users', 'country'] as $newFolder) {
			self::assertSame([], glob("$this->root/www/img/$newFolder/*-$id-*"));
		}
		self::assertSame(0, $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*'));
	}


	private function imageOf(string $table, int $id): string
	{
		$query = TestDatabase::pdo()->prepare("SELECT image FROM $table WHERE id = ?");
		$query->execute([$id]);
		$image = $query->fetchColumn();
		self::assertIsString($image);

		return $image;
	}


	/** @param positive-int|null $size */
	private function png(?int $size = null): StreamInterface
	{
		$png = (string) base64_decode(self::Png, true);
		if ($size === null) {
			return Utils::streamFor($png);
		}

		$file = tmpfile();
		self::assertIsResource($file);
		fwrite($file, $png);
		self::assertTrue(ftruncate($file, $size));
		rewind($file);

		return Utils::streamFor($file);
	}
}
