<?php declare(strict_types=1);

namespace Tests\E2E;

use App\Model\DTO\Babysitter\VideoFile;
use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\Search\SearchType;
use App\Model\Repository\BabysitterVideoRepository;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\FileTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\Http\TestWebClient;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * The colour of a user is printed into the pages of colleagues (documents, lists, the calendar).
 * The profile must store a colour and nothing else, and a list must not print what is not a colour.
 */
final class UserColourHttpTest extends DatabaseTestCase
{
	private const string Original = '#8A2062';

	private TestWebClient $web;
	private int $userId;


	protected function setUp(): void
	{
		parent::setUp();
		$this->userId = TestDatabase::createUser([UserTableMap::COL_COLOR => self::Original]);
		$this->web = new TestWebClient();
		self::assertSame(303, $this->web->login('test.user@example.test', 'secret123!')->getStatusCode());
	}


	protected function tearDown(): void
	{
		if (isset($this->web)) {
			$this->web->stop();
		}
		parent::tearDown();
	}


	/** @return iterable<string, array{string, bool}> */
	public static function colours(): iterable
	{
		yield 'hex' => ['#00aa55', true];
		yield 'name' => ['blue', true];
		yield 'second declaration' => ['red;zoom:9', false];
		yield 'function' => ['url(//x)', false];
		yield 'markup' => ['"><b>', false];
	}


	#[DataProvider('colours')]
	public function testAutosaveStoresOnlyAColour(string $colour, bool $accepted): void
	{
		$response = $this->web->post($this->profilePage(), [
			'_do' => 'autosavePartial',
			'id' => (string) $this->userId,
			'__autosave_context' => 'user.profile',
			'__autosave_field' => 'color',
			'__autosave_value' => $colour,
		], ['X-Requested-With' => 'XMLHttpRequest']);

		self::assertSame($accepted ? 200 : 400, $response->getStatusCode());
		self::assertSame($accepted ? $colour : self::Original, $this->storedColour());
	}


	/** @return array<string, array{string}> */
	public static function lists(): array
	{
		return [
			'users' => ['/user-management'],
			'turnuses' => ['/turnus'],
			'videos' => ['/babysitter/update/%d?tab=video'],
			'documents' => ['/babysitter/update/%d?tab=documents'],
			'documents of a turnus' => ['/turnus/update/1'],
			'open tasks' => ['/todo'],
			'closed tasks' => ['/todo/closed'],
			'proposals' => ['/proposal'],
			'families' => ['/family'],
			'projects' => ['/project'],
			'search' => ['/?do=search-search&search-term=Hladana&search-type=' . SearchType::FAMILY->value],
			'mobile search' => ['/?do=search-searchMobile&search-term=Hladana'],
		];
	}


	#[DataProvider('lists')]
	public function testListPrintsOnlyAColour(string $page): void
	{
		// Stored before the profile checked the value; it fits the ten characters of the column.
		$tamperingUserId = TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'tampering.user@example.test',
			UserTableMap::COL_ACRONYM => 'XX',
			UserTableMap::COL_COLOR => 'red;zoom:9',
		]);
		$babysitterId = TestDatabase::createBabysitter();
		foreach ([$this->userId, $tamperingUserId] as $userId) {
			foreach ([FamilyType::FAMILY, FamilyType::PROJECT] as $type) {
				TestDatabase::createFamily([
					FamilyTableMap::COL_SURNAME => 'Hladana',
					FamilyTableMap::COL_TYPE => $type->value,
					FamilyTableMap::COL_USER_ID => $userId,
				]);
			}
			// Not finished and done; the user gave the first one and works on the second one.
			TestDatabase::insert(TodoClientTableMap::TABLE_NAME, [TodoClientTableMap::COL_STATUS => 2, TodoClientTableMap::COL_TODO_FROM_USER => $userId]);
			TestDatabase::insert(TodoClientTableMap::TABLE_NAME, [TodoClientTableMap::COL_STATUS => 1, TodoClientTableMap::COL_TODO_TO_USER_1 => $userId]);
			TestDatabase::insert(FamilyProposalTableMap::TABLE_NAME, [FamilyProposalTableMap::COL_USER_CREATED => $userId, FamilyProposalTableMap::COL_DELETED => 0]);
			foreach (['babysitters/' . $babysitterId, 'turnus/1'] as $dir) {
				TestDatabase::createFile([FileTableMap::COL_DIR => $dir, FileTableMap::COL_USER => $userId]);
			}
			TestDatabase::createTurnus([
				TurnusTableMap::COL_USER_ID => $userId,
				TurnusTableMap::COL_DATE_FROM => date('Y-m-d', strtotime('-1 week')),
				TurnusTableMap::COL_DATE_TO => date('Y-m-d', strtotime('+1 week')),
			]);
			$this->getContainer()->getByType(BabysitterVideoRepository::class)->insertVideo($babysitterId, new VideoFile(
				originalName: 'video.mp4',
				storedName: 'video-' . $userId . '.mp4',
				extension: 'mp4',
				mimeType: 'video/mp4',
				sizeBytes: 1,
				durationSeconds: 1,
				checksumSha256: hash('sha256', (string) $userId),
			), $userId);
		}

		$response = $this->web->get(sprintf($page, $babysitterId));
		self::assertSame(200, $response->getStatusCode());
		$html = (string) $response->getBody();
		// The search answers with the markup in JSON.
		$html = json_validate($html) ? (string) json_decode($html, associative: true)['html'] : $html;

		self::assertStringNotContainsString('zoom:9', $html);
		$badges = [];
		foreach (HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->querySelectorAll('span.badge') as $badge) {
			$badges[trim((string) $badge->textContent)] = $badge->getAttribute('style');
		}
		self::assertSame('background-color:' . self::Original, str_replace(' ', '', $badges['TU'] ?? ''));
		self::assertArrayHasKey('XX', $badges);
		self::assertNull($badges['XX']);
	}


	private function profilePage(): string
	{
		return '/user-management/update/' . $this->userId;
	}


	private function storedColour(): string
	{
		$statement = TestDatabase::pdo()->prepare('SELECT `' . UserTableMap::COL_COLOR . '` FROM `' . UserTableMap::TABLE_NAME . '` WHERE `' . UserTableMap::COL_ID . '` = ?');
		$statement->execute([$this->userId]);

		return (string) $statement->fetchColumn();
	}
}
