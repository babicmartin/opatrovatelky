<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\BabysitterVideoTableMap;
use App\Model\Table\UserTableMap;
use Dom\Element;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * Renders the videos of a babysitter with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class BabysitterVideoRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;

	private int $babysitterId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->babysitterId = TestDatabase::createBabysitter();
		$this->loginAs(UserRole::ADMIN);
	}

	protected function tearDown(): void
	{
		$this->logout();

		parent::tearDown();
	}

	public function testVideosTheNewestFirst(): void
	{
		$userId = TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Nina',
			UserTableMap::COL_SECOND_NAME => 'Nahrávačová',
			UserTableMap::COL_ACRONYM => 'NN',
			UserTableMap::COL_COLOR => '#112233',
			UserTableMap::COL_EMAIL => 'uploader@example.test',
		]);
		$withoutAcronymId = TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Bez',
			UserTableMap::COL_SECOND_NAME => 'Skratky',
			UserTableMap::COL_ACRONYM => '',
			UserTableMap::COL_EMAIL => 'without.acronym@example.test',
		]);
		$longId = $this->createVideo([
			BabysitterVideoTableMap::COL_ORIGINAL_NAME => 'Dlhé & "video".mp4',
			BabysitterVideoTableMap::COL_SIZE_BYTES => 157_286_400,
			BabysitterVideoTableMap::COL_DURATION_SECONDS => 3725,
			BabysitterVideoTableMap::COL_UPLOADED_BY_USER_ID => $userId,
			BabysitterVideoTableMap::COL_UPLOADED_AT => '2026-06-05 14:30:00',
		]);
		$shortId = $this->createVideo([
			BabysitterVideoTableMap::COL_ORIGINAL_NAME => 'kratke.webm',
			BabysitterVideoTableMap::COL_MIME_TYPE => 'video/webm',
			BabysitterVideoTableMap::COL_SIZE_BYTES => 1536,
			BabysitterVideoTableMap::COL_DURATION_SECONDS => 65,
			BabysitterVideoTableMap::COL_UPLOADED_BY_USER_ID => $withoutAcronymId,
			BabysitterVideoTableMap::COL_UPLOADED_AT => '2026-06-06 08:05:00',
		]);
		$unknownId = $this->createVideo([
			BabysitterVideoTableMap::COL_ORIGINAL_NAME => 'neznama-dlzka.mp4',
			BabysitterVideoTableMap::COL_SIZE_BYTES => 512,
			BabysitterVideoTableMap::COL_DURATION_SECONDS => null,
			BabysitterVideoTableMap::COL_UPLOADED_BY_USER_ID => 999_999,
			BabysitterVideoTableMap::COL_UPLOADED_AT => '2026-06-07 00:00:00',
		]);
		$hugeId = $this->createVideo([
			BabysitterVideoTableMap::COL_ORIGINAL_NAME => 'velke.mp4',
			BabysitterVideoTableMap::COL_SIZE_BYTES => 1_610_612_736,
			BabysitterVideoTableMap::COL_DURATION_SECONDS => 0,
			BabysitterVideoTableMap::COL_UPLOADED_BY_USER_ID => $userId,
			BabysitterVideoTableMap::COL_UPLOADED_AT => '2026-06-04 23:59:59',
		]);
		$this->createVideo([BabysitterVideoTableMap::COL_ACTIVE => 0]);
		$this->createVideo([BabysitterVideoTableMap::COL_BABYSITTER_ID => $this->babysitterId + 1]);

		self::assertSame([
			[$unknownId, $unknownId, $unknownId, 'video/mp4', 'neznama-dlzka.mp4', '07.06.2026 00:00', '', null, '', '-', '512 B', 'video/mp4'],
			[$shortId, $shortId, $shortId, 'video/webm', 'kratke.webm', '06.06.2026 08:05', 'Bez Skratky', null, '', '1:05', '1,50 kB', 'video/webm'],
			[$longId, $longId, $longId, 'video/mp4', 'Dlhé & "video".mp4', '05.06.2026 14:30', 'NN', '#112233', 'Nina Nahrávačová', '1:02:05', '150,00 MB', 'video/mp4'],
			[$hugeId, $hugeId, $hugeId, 'video/mp4', 'velke.mp4', '04.06.2026 23:59', 'NN', '#112233', 'Nina Nahrávačová', '-', '1,50 GB', 'video/mp4'],
		], $this->readVideos());
	}

	public function testRoleWithoutTheRightSeesNoDeleteButton(): void
	{
		$id = $this->createVideo([]);
		$this->logout();
		$this->loginAs(UserRole::DEALER);

		self::assertSame([$id, $id, 0], array_slice($this->readVideos()[0] ?? [], 0, 3));
	}

	public function testEmptyListSaysSo(): void
	{
		$table = $this->renderTable();

		self::assertSame('Zatiaľ nie je nahraté žiadne video.', $this->text($table->querySelector('tbody')));
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createVideo(array $overrides): int
	{
		return TestDatabase::insert(BabysitterVideoTableMap::TABLE_NAME, $overrides + [
			BabysitterVideoTableMap::COL_BABYSITTER_ID => $this->babysitterId,
			BabysitterVideoTableMap::COL_ORIGINAL_NAME => 'video.mp4',
			BabysitterVideoTableMap::COL_STORED_NAME => 'stored-' . bin2hex(random_bytes(6)) . '.mp4',
			BabysitterVideoTableMap::COL_EXTENSION => 'mp4',
			BabysitterVideoTableMap::COL_MIME_TYPE => 'video/mp4',
			BabysitterVideoTableMap::COL_SIZE_BYTES => 1,
			BabysitterVideoTableMap::COL_DURATION_SECONDS => 1,
			BabysitterVideoTableMap::COL_CHECKSUM_SHA256 => str_repeat('0', 64),
			BabysitterVideoTableMap::COL_UPLOADED_BY_USER_ID => 1,
			BabysitterVideoTableMap::COL_UPLOADED_AT => '2026-06-01 10:00:00',
			BabysitterVideoTableMap::COL_ACTIVE => 1,
		]);
	}

	private function renderTable(): Element
	{
		$table = $this->renderDocument('Admin:Babysitter', ['action' => 'update', 'id' => $this->babysitterId, 'tab' => 'video'])
			->querySelector('.babysitter-video-table');
		self::assertNotNull($table);

		return $table;
	}

	/**
	 * @return list<list<string|int|null>> ID played, downloaded and deleted, type and name of the source,
	 *     uploaded at, uploader with colour and title, duration, size, type
	 */
	private function readVideos(): array
	{
		return array_map(function (Element $row): array {
			[$video, $uploadedAt, $uploader, $duration, $size, $type, $buttons] = $this->findAll($row, 'td');
			$source = $video->querySelector('source');
			$badge = $uploader->querySelector('.badge');
			$deleteForm = (string) $buttons->querySelector('form')?->getAttribute('id');

			return [
				$this->readId($source?->getAttribute('src')),
				$this->readId($buttons->querySelector('a')?->getAttribute('href')),
				(int) preg_replace('~^frm-babysitterVideos-deleteForm-~', '', $deleteForm),
				(string) $source?->getAttribute('type'),
				$this->text($video->querySelector('.fw-bold')),
				$this->text($uploadedAt),
				$this->text($uploader),
				$this->readColor($badge),
				(string) $badge?->getAttribute('title'),
				$this->text($duration),
				$this->text($size),
				$this->text($type),
			];
		}, $this->findAll($this->renderTable(), 'tbody tr'));
	}

	private function readId(?string $url): int
	{
		parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);

		return (int) (is_string($query['babysitterVideos-id'] ?? null) ? $query['babysitterVideos-id'] : 0);
	}
}
