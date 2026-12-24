<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Babysitter\BabysitterVideoRow;
use App\Model\DTO\Babysitter\VideoFile;
use App\Model\Repository\BabysitterVideoRepository;
use App\Model\Table\BabysitterVideoTableMap;
use App\Model\Table\UserTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class BabysitterVideoRepositoryTest extends DatabaseTestCase
{
	public function testVideoIsReadBackWithItsUploader(): void
	{
		$userId = TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'video.uploader@example.test',
			UserTableMap::COL_NAME => 'Vera',
			UserTableMap::COL_SECOND_NAME => 'Nova',
			UserTableMap::COL_ACRONYM => 'VN',
			UserTableMap::COL_COLOR => '#112233',
		]);
		$babysitterId = TestDatabase::createBabysitter();
		$file = $this->createFile('stored.mp4', 75);

		$id = $this->repository()->insertVideo($babysitterId, $file, $userId);
		$this->setUploadedAt($id, '2026-03-04 05:06:07');

		$expected = new BabysitterVideoRow($id, $file, new DateTimeImmutable('2026-03-04 05:06:07'), 'Vera Nova', 'VN', '#112233');
		self::assertEquals([$expected], $this->repository()->findForBabysitter($babysitterId));
		self::assertEquals($expected, $this->repository()->findForBabysitterById($babysitterId, $id));
	}

	public function testVideoWithoutLengthAndUploaderIsStillListed(): void
	{
		$babysitterId = TestDatabase::createBabysitter();
		$id = $this->repository()->insertVideo($babysitterId, $this->createFile('stored.mp4', null), 999_999);

		$video = $this->repository()->findForBabysitterById($babysitterId, $id);

		self::assertNotNull($video);
		self::assertNull($video->file->durationSeconds);
		self::assertSame(['', '', ''], [$video->userName, $video->userAcronym, $video->userColor]);
	}

	public function testNewestVideoIsFirst(): void
	{
		$babysitterId = TestDatabase::createBabysitter();
		$ids = [];
		foreach (['2026-01-02', '2026-01-03', '2026-01-02'] as $index => $date) {
			$ids[] = $id = $this->repository()->insertVideo($babysitterId, $this->createFile($index . '.mp4', 1), 1);
			$this->setUploadedAt($id, $date . ' 10:00:00');
		}

		self::assertSame([$ids[1], $ids[2], $ids[0]], array_column($this->repository()->findForBabysitter($babysitterId), 'id'));
	}

	public function testVideoOfAnotherBabysitterAndADeletedOneAreNotFound(): void
	{
		$ownerId = TestDatabase::createBabysitter();
		$otherId = TestDatabase::createBabysitter();
		$id = $this->repository()->insertVideo($ownerId, $this->createFile('stored.mp4', 1), 1);

		self::assertNull($this->repository()->findForBabysitterById($otherId, $id));
		self::assertSame([], $this->repository()->findForBabysitter($otherId));

		$this->repository()->softDelete($id, 1);
		self::assertNull($this->repository()->findForBabysitterById($ownerId, $id));
		self::assertSame([], $this->repository()->findForBabysitter($ownerId));
	}

	private function repository(): BabysitterVideoRepository
	{
		return $this->getContainer()->getByType(BabysitterVideoRepository::class);
	}

	private function createFile(string $storedName, ?int $durationSeconds): VideoFile
	{
		return new VideoFile('original.mp4', $storedName, 'mp4', 'video/mp4', 12_345, $durationSeconds, hash('sha256', $storedName));
	}

	private function setUploadedAt(int $id, string $date): void
	{
		$this->getDatabase()->table(BabysitterVideoTableMap::TABLE_NAME)->wherePrimary($id)
			->update([BabysitterVideoTableMap::COL_UPLOADED_AT => $date]);
	}
}
