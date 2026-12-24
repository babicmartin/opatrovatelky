<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Document\DocumentInput;
use App\Model\DTO\Document\DocumentRow;
use App\Model\Repository\FileRepository;
use App\Model\Table\FileTableMap;
use App\Model\Table\UserTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class FileRepositoryTest extends DatabaseTestCase
{
	public function testFileRepositoryFindsUpdatesAndSoftDeletesDocuments(): void
	{
		$repository = $this->repository();
		$userId = TestDatabase::createUser([
			UserTableMap::COL_ACRONYM => 'FD',
			UserTableMap::COL_COLOR => '#778899',
			UserTableMap::COL_EMAIL => 'file.documents@example.test',
		]);
		$documentId = TestDatabase::createFile([
			FileTableMap::COL_DIR => 'families-orders/55',
			FileTableMap::COL_NAME => 'contract.pdf',
			FileTableMap::COL_TYPE => 'application/pdf',
			FileTableMap::COL_USER => $userId,
			FileTableMap::COL_UPLOAD => '2026-06-05 14:30:00',
			FileTableMap::COL_VALID_FROM => '2026-06-01',
			FileTableMap::COL_VALID_TO => '2026-06-30',
			FileTableMap::COL_NOTICE => 'Initial notice',
			FileTableMap::COL_STATUS => 1,
		]);
		TestDatabase::createFile([
			FileTableMap::COL_DIR => 'families-orders/55',
			FileTableMap::COL_NAME => 'inactive.pdf',
			FileTableMap::COL_ACTIVE => 0,
		]);

		$documents = $repository->findDocuments('families-orders', 55);
		$document = $repository->findDocument('families-orders', 55, $documentId);
		$insertedId = $repository->insertDocument('families-orders', 55, 'new.pdf', 'application/pdf', $userId);
		$repository->updateDocument($documentId, new DocumentInput(
			notice: 'Updated notice',
			validFrom: new DateTimeImmutable('2026-07-01'),
			validTo: new DateTimeImmutable('2026-07-31'),
			statusId: 1,
		));
		$repository->softDelete($insertedId);

		$expected = new DocumentRow(
			id: $documentId,
			name: 'contract.pdf',
			type: 'application/pdf',
			uploadedAt: new DateTimeImmutable('2026-06-05 14:30:00'),
			notice: 'Initial notice',
			validFrom: new DateTimeImmutable('2026-06-01'),
			validTo: new DateTimeImmutable('2026-06-30'),
			statusId: 1,
			userAcronym: 'FD',
			userColor: '#778899',
		);
		self::assertEquals([$expected], $documents);
		self::assertEquals($expected, $document);

		$updatedDocument = $this->getDatabase()->table(FileTableMap::TABLE_NAME)->get($documentId);
		$insertedDocument = $this->getDatabase()->table(FileTableMap::TABLE_NAME)->get($insertedId);
		self::assertNotNull($updatedDocument);
		self::assertSame('Updated notice', $updatedDocument->{FileTableMap::COL_NOTICE});
		self::assertSame('2026-07-01', $updatedDocument->{FileTableMap::COL_VALID_FROM}->format('Y-m-d'));
		self::assertNotNull($insertedDocument);
		self::assertSame('families-orders/55', $insertedDocument->{FileTableMap::COL_DIR});
		self::assertSame(0, (int) $insertedDocument->{FileTableMap::COL_ACTIVE});
	}

	public function testNewestDocumentIsFirstAndEmptyColumnsAreEmptyValues(): void
	{
		$dir = [FileTableMap::COL_DIR => 'partners/8'];
		$firstId = TestDatabase::createFile($dir);
		$secondId = TestDatabase::createFile($dir + [
			FileTableMap::COL_TYPE => null,
			FileTableMap::COL_USER => 999_999,
			FileTableMap::COL_UPLOAD => '0000-00-00 00:00:00',
			FileTableMap::COL_VALID_FROM => null,
			FileTableMap::COL_VALID_TO => null,
		]);

		$documents = $this->repository()->findDocuments('partners', 8);

		self::assertSame([$secondId, $firstId], array_column($documents, 'id'));
		self::assertSame('file', $documents[0]->type);
		self::assertSame([null, null, null], [$documents[0]->uploadedAt, $documents[0]->validFrom, $documents[0]->validTo]);
		self::assertSame(['', ''], [$documents[0]->userAcronym, $documents[0]->userColor]);
	}

	public function testStatusIsWrittenOnlyWhenTheModuleHasOne(): void
	{
		$id = TestDatabase::createFile([FileTableMap::COL_DIR => 'turnus/8', FileTableMap::COL_STATUS => 3]);

		$this->repository()->updateDocument($id, new DocumentInput('Bez stavu', null, null, null));
		self::assertSame(3, $this->repository()->findDocument('turnus', 8, $id)?->statusId);

		$this->repository()->updateDocument($id, new DocumentInput('Nula je stav', null, null, 0));
		self::assertSame(0, $this->repository()->findDocument('turnus', 8, $id)?->statusId);
	}

	/** The owner and the folder come from the page, only the ID of the document from the browser. */
	public function testDocumentIsFoundOnlyThroughItsOwner(): void
	{
		$repository = $this->repository();
		$id = TestDatabase::createFile([FileTableMap::COL_DIR => 'families/8']);
		$deletedId = TestDatabase::createFile([FileTableMap::COL_DIR => 'families/8', FileTableMap::COL_ACTIVE => 0]);

		self::assertSame($id, $repository->findDocument('families', 8, $id)?->id);
		self::assertTrue($repository->documentExists(['families'], 8, $id));
		self::assertTrue($repository->documentExists(['families-orders', 'families'], 8, $id));

		foreach ([['families', 88, $id], ['families', 0, $id], ['partners', 8, $id], ['families', 8, $deletedId], ['families', 8, 999_999]] as [$dir, $ownerId, $documentId]) {
			self::assertNull($repository->findDocument($dir, $ownerId, $documentId));
			self::assertFalse($repository->documentExists([$dir], $ownerId, $documentId));
		}
		self::assertFalse($repository->documentExists([], 8, $id));
	}

	private function repository(): FileRepository
	{
		return $this->getContainer()->getByType(FileRepository::class);
	}
}
