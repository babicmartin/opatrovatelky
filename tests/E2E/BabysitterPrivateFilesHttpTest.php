<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\DataProvider\Directory\DirectoryProvider;
use App\Model\DataProvider\Directory\StorageDirProvider;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Repository\BabysitterVideoRepository;
use App\Model\Table\BabysitterVideoTableMap;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\FileTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\UserTableMap;
use Dom\HTMLDocument;
use GuzzleHttp\Psr7\Message;
use GuzzleHttp\Psr7\Utils;
use Nette\Utils\FileSystem;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Process\Process;
use Tests\Support\Database\TestDatabase;
use Tests\Support\Fixture\BabysitterPrivateFiles;
use Tests\Support\Http\TestWebClient;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class BabysitterPrivateFilesHttpTest extends DatabaseTestCase
{
	private TestWebClient $web;
	private BabysitterPrivateFiles $first;
	private BabysitterPrivateFiles $second;
	private int $userId;

	/** @var list<string> */
	private array $paths = [];


	protected function setUp(): void
	{
		parent::setUp();
		$container = $this->getContainer();
		$root = $container->getByType(DirectoryProvider::class)->getRootDir();
		$storage = $container->getByType(StorageDirProvider::class);
		self::assertStringStartsWith('temp/test/', $storage->getPrivateDocuments());
		self::assertStringStartsWith('temp/test/', $storage->getPrivateVideos());
		$sample = file_get_contents(__DIR__ . '/../Support/fixtures/sample-video.mp4');
		self::assertIsString($sample);
		$this->userId = TestDatabase::createUser();
		$createCard = fn(string $label): BabysitterPrivateFiles => new BabysitterPrivateFiles(
			$label,
			$root . '/' . $storage->getPrivateDocuments(),
			$root . '/' . $storage->getPrivateVideos(),
			$sample,
			$this->userId,
			$container->getByType(BabysitterVideoRepository::class),
		);
		$this->first = $createCard('alpha');
		$this->second = $createCard('bravo');
		foreach ([$this->first, $this->second] as $card) {
			foreach ([$card->documentPath => $card->documentContents, $card->videoPath => $card->videoContents] as $path => $contents) {
				self::assertTrue(mkdir(dirname($path), recursive: true));
				$this->paths[] = $path;
				self::assertSame(strlen($contents), file_put_contents($path, $contents));
			}
		}
		$this->web = new TestWebClient();
		self::assertSame(303, $this->web->login('test.user@example.test', 'secret123!')->getStatusCode());
	}


	protected function tearDown(): void
	{
		if (isset($this->web)) {
			$this->web->stop();
		}
		foreach ($this->paths as $path) {
			if (is_file($path)) {
				unlink($path);
			}
			rmdir(dirname($path));
		}
		parent::tearDown();
	}


	public function testCardsListAndServeTheirOwnFiles(): void
	{
		foreach ([[$this->first, $this->second], [$this->second, $this->first]] as [$card, $other]) {
			$documents = $this->openTab($card, 'documents');
			self::assertStringContainsString($card->notice, $documents);
			self::assertStringNotContainsString($other->notice, $documents);
			$download = $this->web->get($this->getLink($documents, 'babysitterDocuments-download'));
			$this->assertFileResponse($download, 'attachment', basename($card->documentPath), $card->documentContents);

			$videos = $this->openTab($card, 'video');
			self::assertStringContainsString($card->videoName, $videos);
			self::assertStringNotContainsString($other->videoName, $videos);
			$download = $this->web->get($this->getLink($videos, 'babysitterVideos-download'));
			$this->assertFileResponse($download, 'attachment', $card->videoName, $card->videoContents);
			$playback = $this->web->get($this->getLink($videos, 'babysitterVideos-play'));
			$this->assertFileResponse($playback, 'inline', $card->videoName, $card->videoContents);
		}
	}


	/** @return array<string, array{string, string}> */
	public static function privateFileActions(): array
	{
		return [
			// Deleting is a form: a foreign document is in DocumentSecurityHttpTest, a foreign video in the test below.
			'document download' => ['documents', 'babysitterDocuments-download'],
			'video download' => ['video', 'babysitterVideos-download'],
			'video playback' => ['video', 'babysitterVideos-play'],
		];
	}


	#[DataProvider('privateFileActions')]
	public function testOtherCardCannotAccessOrChangeFile(string $tab, string $signal): void
	{
		$firstBefore = $this->readFileState($this->first);
		$secondBefore = $this->readFileState($this->second);
		$auditCount = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*');
		foreach ([[$this->first, $this->second], [$this->second, $this->first]] as [$owner, $other]) {
			$link = $this->getLink($this->openTab($owner, $tab), $signal);
			self::assertSame($owner->getPagePath(), parse_url($link, PHP_URL_PATH));
			$query = parse_url($link, PHP_URL_QUERY);
			self::assertIsString($query);
			$response = $this->web->get($other->getPagePath() . '?' . $query);
			self::assertSame(404, $response->getStatusCode());
			self::assertFalse($response->hasHeader('Content-Disposition'));
			$reply = str_replace('\\', '/', Message::toString($response));
			foreach ([$owner, $other] as $card) {
				foreach ([
					$card->surname, $card->notice, basename($card->documentPath), $card->videoName, basename($card->videoPath),
					'babysitters/' . $card->ownerId, 'Document content ' . $card->label, 'Video content ' . $card->label,
				] as $privateValue) {
					self::assertStringNotContainsString($privateValue, $reply);
				}
			}
			self::assertSame($firstBefore, $this->readFileState($this->first));
			self::assertSame($secondBefore, $this->readFileState($this->second));
			self::assertSame($auditCount, $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*'));
		}
	}


	public function testVideoUploadToAPageWithoutABabysitterIsRefused(): void
	{
		$container = $this->getContainer();
		$storage = $container->getByType(StorageDirProvider::class)->getPrivateVideos();
		$orphanDirectory = $container->getByType(DirectoryProvider::class)->getRootDir() . '/' . $storage . '/babysitters/0';
		self::assertDirectoryDoesNotExist($orphanDirectory);
		$videos = $this->getDatabase()->table(BabysitterVideoTableMap::TABLE_NAME)->count('*');
		$changes = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*');

		// The list page loads no babysitter, yet the component of the card answers there too.
		$list = $this->web->get('/babysitter');
		self::assertSame(200, $list->getStatusCode());
		$token = HTMLDocument::createFromString((string) $list->getBody(), LIBXML_NOERROR, 'UTF-8')
			->querySelector('input[name="_token_"]')
			?->getAttribute('value');
		self::assertIsString($token);

		try {
			$response = $this->web->postUpload(
				'/babysitter',
				['_do' => 'babysitterVideos-uploadForm-submit', '_token_' => $token, 'upload' => ''],
				'video',
				'orphan.mp4',
				Utils::streamFor(Utils::tryFopen(__DIR__ . '/../Support/fixtures/sample-video.mp4', 'rb')),
			);

			self::assertSame(404, $response->getStatusCode());
			self::assertDirectoryDoesNotExist($orphanDirectory);
		} finally {
			FileSystem::delete($orphanDirectory);
		}
		self::assertSame($videos, $this->getDatabase()->table(BabysitterVideoTableMap::TABLE_NAME)->count('*'));
		self::assertSame($changes, $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*'));
	}


	public function testVideoIsDeletedOnlyByItsOwnForm(): void
	{
		$card = $this->first;
		$other = $this->second;
		$cardBefore = $this->readFileState($card);
		$otherBefore = $this->readFileState($other);
		$logs = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME);
		$auditCount = $logs->count('*');
		$page = $card->getPagePath() . '?tab=video';

		// An address that deletes can be pasted, linked or prefetched; deleting needs a submitted form.
		self::assertStringNotContainsString('do=babysitterVideos-delete', $this->openTab($card, 'video'));
		$link = $this->web->get($page . '&do=babysitterVideos-delete&babysitterVideos-id=' . $card->videoId);
		self::assertSame(403, $link->getStatusCode());

		$submit = static fn(int $videoId): array => ['_do' => 'babysitterVideos-deleteForm-' . $videoId . '-submit', 'delete' => ''];
		self::assertSame(404, $this->web->post($page, $submit($other->videoId))->getStatusCode());
		self::assertSame(403, $this->web->post($page, $submit($card->videoId) + ['_token_' => 'invalid'])->getStatusCode());

		self::assertSame($cardBefore, $this->readFileState($card));
		self::assertSame($otherBefore, $this->readFileState($other));
		self::assertSame($auditCount, $logs->count('*'));
	}


	public function testDeletingOwnFilesPreservesTheOtherCard(): void
	{
		$card = $this->first;
		$otherBefore = $this->readFileState($this->second);
		$logs = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME);
		$auditCount = $logs->count('*');
		$deleted = $this->web->submitForm($card->getPagePath() . '?tab=documents', 'frm-babysitterDocuments-deleteForm-' . $card->documentId);
		self::assertSame(303, $deleted->getStatusCode());
		$document =$this->getDatabase()->table(FileTableMap::TABLE_NAME)->get($card->documentId);
		self::assertNotNull($document);
		self::assertSame(0, (int) $document[FileTableMap::COL_ACTIVE]);
		self::assertSame($card->documentContents, file_get_contents($card->documentPath));
		self::assertSame($auditCount + 1, $logs->count('*'));
		self::assertSame($otherBefore, $this->readFileState($this->second));

		$deleted = $this->web->submitForm($card->getPagePath() . '?tab=video', 'frm-babysitterVideos-deleteForm-' . $card->videoId);
		self::assertSame(303, $deleted->getStatusCode());
		$video = $this->getDatabase()->table(BabysitterVideoTableMap::TABLE_NAME)->get($card->videoId);
		self::assertNotNull($video);
		self::assertSame(0, (int) $video[BabysitterVideoTableMap::COL_ACTIVE]);
		self::assertSame($this->userId, (int) $video[BabysitterVideoTableMap::COL_DELETED_BY_USER_ID]);
		self::assertNotNull($video[BabysitterVideoTableMap::COL_DELETED_AT]);
		clearstatcache(true, $card->videoPath);
		self::assertFileDoesNotExist($card->videoPath);
		self::assertSame($auditCount + 2, $logs->count('*'));
		self::assertSame($otherBefore, $this->readFileState($this->second));
	}


	/** A file left on the disk without anybody knowing would break the promise that the recording is gone. */
	public function testVideoStaysInTheListWhenItsFileCannotBeDeleted(): void
	{
		$card = $this->first;
		$row = $this->readRawRow(BabysitterVideoTableMap::TABLE_NAME, $card->videoId);
		$auditCount = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*');
		$page = $card->getPagePath() . '?tab=video';
		$formId = 'frm-babysitterVideos-deleteForm-' . $card->videoId;

		$this->protectFromDeleting($card->videoPath, true);
		try {
			$response = $this->web->submitForm($page, $formId);
		} finally {
			$this->protectFromDeleting($card->videoPath, false);
		}

		self::assertSame(303, $response->getStatusCode());
		$html = (string) $this->web->get($response->getHeaderLine('Location'))->getBody();
		self::assertStringContainsString('Video sa nepodarilo vymazať.', $html);
		self::assertStringContainsString($card->videoName, $html);
		self::assertStringEqualsFile($card->videoPath, $card->videoContents);
		self::assertSame($row, $this->readRawRow(BabysitterVideoTableMap::TABLE_NAME, $card->videoId));
		self::assertSame($auditCount, $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*'));

		self::assertSame(303, $this->web->submitForm($page, $formId)->getStatusCode());
		clearstatcache(true, $card->videoPath);
		self::assertFileDoesNotExist($card->videoPath);
		self::assertSame($auditCount + 1, $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*'));
	}


	/** @return array<string, array{UserRole, bool}> */
	public static function videoDeletingRoles(): array
	{
		return [
			'junior' => [UserRole::DEALER_JUNIOR, false],
			'manager' => [UserRole::DEALER, false],
			'CEO' => [UserRole::CEO, true],
		];
	}


	#[DataProvider('videoDeletingRoles')]
	public function testVideoIsDeletedOnlyByARoleWithTheRight(UserRole $role, bool $allowed): void
	{
		$card = $this->first;
		$formId = 'babysitterVideos-deleteForm-' . $card->videoId;
		$before = $this->readFileState($card);
		$auditCount = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*');
		TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'video.role@example.test',
			UserTableMap::COL_PERMISSION => $role->getPermissionId(),
		]);
		$this->web->stop();
		$this->web = new TestWebClient();
		self::assertSame(303, $this->web->login('video.role@example.test', 'secret123!')->getStatusCode());

		$page = $this->openTab($card, 'video');
		self::assertStringContainsString($card->videoName, $page);
		self::assertSame($allowed, str_contains($page, 'id="frm-' . $formId . '"'));
		$response = $allowed
			? $this->web->submitForm($card->getPagePath() . '?tab=video', 'frm-' . $formId)
			: $this->web->post($card->getPagePath() . '?tab=video', ['_do' => $formId . '-submit', 'delete' => '']);
		self::assertSame($allowed ? 303 : 403, $response->getStatusCode());

		clearstatcache(true, $card->videoPath);
		if ($allowed) {
			self::assertFileDoesNotExist($card->videoPath);
			self::assertSame($auditCount + 1, $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*'));
		} else {
			self::assertSame($before, $this->readFileState($card));
			self::assertSame($auditCount, $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*'));
		}
	}


	/** @return array<string, array{array<string, int>, int}> */
	public static function cardsWithAPdf(): array
	{
		return [
			'babysitter' => [[], 200],
			'deactivated card' => [[OpatrovatelkaTableMap::COL_ACTIVE => 0], 404],
			'worker' => [[OpatrovatelkaTableMap::COL_TYPE => PersonType::WORKER->value], 403],
		];
	}


	/**
	 * The PDF stays on the disk, so its address must not work for a card the detail page refuses.
	 * @param array<string, int> $change
	 */
	#[DataProvider('cardsWithAPdf')]
	public function testPdfIsServedOnlyForACardThatMayHaveIt(array $change, int $expectedCode): void
	{
		$container = $this->getContainer();
		$directory = $container->getByType(StorageDirProvider::class)->getBabysitterPdf();
		self::assertStringStartsWith('temp/test/', $directory);
		$path = $container->getByType(DirectoryProvider::class)->getRootDir() . '/' . $directory . '/' . $this->first->ownerId . '.pdf';
		$contents = "%PDF-1.4\n%Profile of alpha\n%%EOF\n";
		FileSystem::write($path, $contents);
		if ($change !== []) {
			$this->getDatabase()->table(OpatrovatelkaTableMap::TABLE_NAME)->wherePrimary($this->first->ownerId)->update($change);
		}
		// The list page does not load the card, so nothing but the signal itself can refuse it.
		$link = '/babysitter/default/' . $this->first->ownerId . '?do=downloadPdf';

		try {
			$response = $this->web->get($link);
			$this->web->stop();
			$this->web = new TestWebClient();
			$guest = $this->web->get($link);
		} finally {
			FileSystem::delete($path);
		}

		if ($expectedCode === 200) {
			$this->assertFileResponse($response, 'attachment', 'babysitter-' . $this->first->ownerId . '.pdf', $contents);
		} else {
			self::assertSame($expectedCode, $response->getStatusCode());
			self::assertFalse($response->hasHeader('Content-Disposition'));
			self::assertStringNotContainsString('Profile of alpha', (string) $response->getBody());
		}
		self::assertSame(302, $guest->getStatusCode());
		self::assertSame('/login/', parse_url($guest->getHeaderLine('Location'), PHP_URL_PATH));
	}


	private function protectFromDeleting(string $path, bool $protect): void
	{
		if (PHP_OS_FAMILY !== 'Windows') {
			self::assertTrue(chmod(dirname($path), $protect ? 0555 : 0777));
			return;
		}

		// DE: delete the file itself, DC: delete a file of the folder; *S-1-1-0 is Everyone in every language
		foreach ([$path => '(DE)', dirname($path) => '(DC)'] as $target => $right) {
			(new Process(['icacls', str_replace('/', '\\', $target), ...($protect ? ['/deny', '*S-1-1-0:' . $right] : ['/remove:d', '*S-1-1-0'])]))->mustRun();
		}
	}


	private function openTab(BabysitterPrivateFiles $card, string $tab): string
	{
		$response = $this->web->get($card->getPagePath() . '?tab=' . $tab);
		self::assertSame(200, $response->getStatusCode());
		return (string) $response->getBody();
	}


	private function getLink(string $html, string $signal): string
	{
		$dom = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
		$attribute = $signal === 'babysitterVideos-play' ? 'src' : 'href';
		$links = $dom->querySelectorAll('[' . $attribute . '*="do=' . $signal . '"]');
		self::assertCount(1, $links, $signal);
		$link = $links->item(0)?->getAttribute($attribute);
		self::assertIsString($link);
		return $link;
	}


	private function assertFileResponse(ResponseInterface $response, string $disposition, string $name, string $contents): void
	{
		self::assertSame(200, $response->getStatusCode());
		self::assertStringStartsWith($disposition . ';', $response->getHeaderLine('Content-Disposition'));
		self::assertStringContainsString($name, $response->getHeaderLine('Content-Disposition'));
		self::assertSame($contents, (string) $response->getBody());
	}


	/** @return array{document: array<string, mixed>, video: array<string, mixed>, documentHash: string, videoHash: string} */
	private function readFileState(BabysitterPrivateFiles $card): array
	{
		self::assertFileExists($card->documentPath);
		self::assertFileExists($card->videoPath);
		$documentHash = hash_file('sha256', $card->documentPath);
		$videoHash = hash_file('sha256', $card->videoPath);
		self::assertIsString($documentHash);
		self::assertIsString($videoHash);
		return [
			'document' => $this->readRawRow(FileTableMap::TABLE_NAME, $card->documentId),
			'video' => $this->readRawRow(BabysitterVideoTableMap::TABLE_NAME, $card->videoId),
			'documentHash' => $documentHash,
			'videoHash' => $videoHash,
		];
	}


	/** @return array<string, mixed> */
	private function readRawRow(string $table, int $id): array
	{
		$statement = $this->getDatabase()->getConnection()->getPdo()->prepare('SELECT * FROM ' . $table . ' WHERE id = ?');
		$statement->execute([$id]);
		$row = $statement->fetch(PDO::FETCH_ASSOC);
		self::assertIsArray($row);
		return $row;
	}
}
