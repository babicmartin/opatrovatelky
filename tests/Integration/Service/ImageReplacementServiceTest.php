<?php declare(strict_types=1);

namespace Tests\Integration\Service;

use App\Model\DataProvider\Directory\DirectoryProvider;
use App\Model\DataProvider\Directory\StorageDirProvider;
use App\Model\Service\Audit\ChangeAuditLogger;
use App\Model\Service\Image\ImageReplacement;
use App\Model\Service\Image\ImageReplacementService;
use App\Model\Service\Image\InvalidImageException;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Utils\Validator\ImageValidator;
use DateTimeImmutable;
use Nette\Http\FileUpload;
use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * Files live in a temporary project root, so no real photo is ever touched.
 */
final class ImageReplacementServiceTest extends DatabaseTestCase
{
	private const string Now = '2026-12-23 12:00:00';
	private const string Png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

	private string $root;
	private ImageReplacementService $service;

	/** @var list<string> */
	private array $saved = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->root = sys_get_temp_dir() . '/image-replacement-' . bin2hex(random_bytes(6));
		$this->write('www/img/opatrovatelka/2.jpg', 'babysitter 2', '2022-01-01');
		$this->write('www/img/users/empty.jpg', 'placeholder', '2022-01-01');
		$clock = new class (new DateTimeImmutable(self::Now)) implements ClockInterface {
			public function __construct(private readonly DateTimeImmutable $now)
			{
			}

			public function now(): DateTimeImmutable
			{
				return $this->now;
			}
		};
		$this->service = new ImageReplacementService(
			new DirectoryProvider('', '', '', $this->root, ''),
			new StorageDirProvider(
				userImages: 'img/users',
				userImagesEmpty: 'img/users/empty.jpg',
				countryImages: 'img/country',
				documents: '',
				privateDocuments: '',
				privateVideos: '',
				replacedImages: 'private/replaced-images',
				documentTypeImages: '',
				babysitterPdf: '',
			),
			new ImageValidator,
			$this->getContainer()->getByType(ChangeAuditLogger::class),
			$clock,
			$this->getContainer()->getByType(LoggerInterface::class),
		);
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->root);
		parent::tearDown();
	}

	public function testPreviousFileIsSetAsideOutsideThePublicFolderAndLogged(): void
	{
		$this->replace('img/opatrovatelka/2.jpg');

		self::assertCount(1, $this->saved);
		self::assertMatchesRegularExpression('~^babysitter-2-[0-9a-z]{10}\.png$~D', $this->saved[0]);
		self::assertFileExists($this->root . '/www/img/users/' . $this->saved[0]);
		self::assertFileDoesNotExist($this->root . '/www/img/opatrovatelka/2.jpg');
		$setAside = $this->root . '/private/replaced-images/opatrovatelka/2.jpg';
		self::assertStringEqualsFile($setAside, 'babysitter 2');
		self::assertSame((new DateTimeImmutable(self::Now))->getTimestamp(), filemtime($setAside), 'The 30 days start now, not on the day of the upload.');

		$log = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME);
		self::assertSame(1, $log->count('*'));
		$row = $log->fetch();
		self::assertNotNull($row);
		self::assertSame('babysitter.image', $row[ChangeLogTableMap::COL_CONTEXT]);
		self::assertSame(2, (int) $row[ChangeLogTableMap::COL_ENTITY_ID]);
		self::assertSame('2.jpg', $row[ChangeLogTableMap::COL_OLD_VALUE_LABEL]);
		self::assertSame($this->saved[0], $row[ChangeLogTableMap::COL_NEW_VALUE_LABEL]);
		self::assertStringContainsString('replaced-images', (string) $row[ChangeLogTableMap::COL_METADATA]);
	}

	public function testOnlyFilesOlderThanThirtyDaysAreDeleted(): void
	{
		$this->write('private/replaced-images/users/expired.jpg', 'x', '2026-11-23 11:59:59');
		$this->write('private/replaced-images/country/last-day.jpg', 'x', '2026-11-23 12:00:00');
		$this->write('private/replaced-images/users/recent.jpg', 'x', '2026-12-22');

		$this->replace(null);

		self::assertFileDoesNotExist($this->root . '/private/replaced-images/users/expired.jpg');
		self::assertFileExists($this->root . '/private/replaced-images/country/last-day.jpg');
		self::assertFileExists($this->root . '/private/replaced-images/users/recent.jpg');
	}

	/** @return array<string, array{string}> */
	public static function filesThatStay(): array
	{
		return [
			'placeholder shared by everybody' => ['img/users/empty.jpg'],
			'path outside the folder' => ['img/users/../opatrovatelka/2.jpg'],
			'missing file' => ['img/users/missing.jpg'],
		];
	}

	#[DataProvider('filesThatStay')]
	public function testFileThatIsNotAPhotoOfTheRecordStays(string $currentPath): void
	{
		$this->replace($currentPath);

		self::assertCount(1, $this->saved);
		self::assertFileExists($this->root . '/www/img/users/empty.jpg');
		self::assertFileExists($this->root . '/www/img/opatrovatelka/2.jpg');
		self::assertDirectoryDoesNotExist($this->root . '/private/replaced-images');
	}

	public function testFailedSaveKeepsTheCurrentFile(): void
	{
		try {
			$this->replace('img/opatrovatelka/2.jpg', static fn (string $name): never => throw new \LogicException('database down'));
			self::fail('The exception of the save must not be swallowed.');
		} catch (\LogicException $e) {
			self::assertSame('database down', $e->getMessage());
		}

		self::assertStringEqualsFile($this->root . '/www/img/opatrovatelka/2.jpg', 'babysitter 2');
		self::assertSame(['.', '..', 'empty.jpg'], scandir($this->root . '/www/img/users'));
		self::assertSame(0, $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*'));
	}

	/** @return array<string, array{string, string, int, int, string}> */
	public static function refusedUploads(): array
	{
		$png = (string) base64_decode(self::Png, true);

		return [
			'over 10 MB' => ['photo.png', $png, 10 * 1024 * 1024 + 1, UPLOAD_ERR_OK, 'Obrázok môže mať najviac 10 MB.'],
			'text named as an image' => ['photo.png', 'Plain text', 10, UPLOAD_ERR_OK, 'Iba obrázky typu .png, .jpg'],
			'image with another extension' => ['photo.php', $png, 70, UPLOAD_ERR_OK, 'Iba obrázky typu .png, .jpg'],
			'broken upload' => ['photo.png', $png, 70, UPLOAD_ERR_PARTIAL, 'Obrázok sa nepodarilo nahrať.'],
		];
	}

	#[DataProvider('refusedUploads')]
	public function testRefusedUploadChangesNothing(string $name, string $contents, int $size, int $error, string $message): void
	{
		try {
			$this->replace('img/opatrovatelka/2.jpg', upload: $this->upload($name, $contents, $size, $error));
			self::fail('The upload must be refused.');
		} catch (InvalidImageException $e) {
			self::assertSame($message, $e->getMessage());
		}

		self::assertSame([], $this->saved);
		self::assertFileExists($this->root . '/www/img/opatrovatelka/2.jpg');
		self::assertSame(['.', '..', 'empty.jpg'], scandir($this->root . '/www/img/users'));
		self::assertSame(0, $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*'));
	}

	/** @param (callable(string): void)|null $save */
	private function replace(?string $currentPath, ?callable $save = null, ?FileUpload $upload = null): void
	{
		$this->service->replace(
			$upload ?? $this->upload('photo.PNG', (string) base64_decode(self::Png, true)),
			new ImageReplacement('babysitter.image', OpatrovatelkaTableMap::TABLE_NAME, 2, 'img/users', 'babysitter-2', $currentPath),
			$save ?? function (string $name): void {
				$this->saved[] = $name;
			},
		);
	}

	private function upload(string $name, string $contents, ?int $size = null, int $error = UPLOAD_ERR_OK): FileUpload
	{
		$path = $this->root . '/upload.tmp';
		FileSystem::write($path, $contents);

		return new FileUpload([
			'name' => $name,
			'type' => 'image/png',
			'size' => $size ?? strlen($contents),
			'tmp_name' => $path,
			'error' => $error,
		]);
	}

	private function write(string $path, string $contents, string $modified): void
	{
		FileSystem::write($this->root . '/' . $path, $contents);
		touch($this->root . '/' . $path, (new DateTimeImmutable($modified))->getTimestamp());
	}
}
