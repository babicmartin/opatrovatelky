<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Family\FamilyLastRow;
use App\Model\Enum\Family\FamilyType;
use App\Model\Query\Family\FamilyListQuery;
use App\Model\Table\FamilyTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class FamilyListQueryTest extends DatabaseTestCase
{
	public function testFindLastReturnsTheNewestRowsOfTheTypeWithoutDeletedOnes(): void
	{
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Najstarsia']);
		$olderId = TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Starsia']);
		// A status missing in the codelist must not hide the family.
		$newestId = TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Nova', FamilyTableMap::COL_STATUS => 0]);
		TestDatabase::createFamily([FamilyTableMap::COL_DELETED => 1]);
		$projectId = TestDatabase::createFamily([
			FamilyTableMap::COL_SURNAME => 'Projekt',
			FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value,
		]);

		$query = $this->getContainer()->getByType(FamilyListQuery::class);

		self::assertEquals([
			new FamilyLastRow($newestId, 'Maria', 'Nova', 0, '', ''),
			new FamilyLastRow($olderId, 'Maria', 'Starsia', 1, 'Aktívna', '#198754'),
		], $query->findLast(FamilyType::FAMILY, 2));
		self::assertEquals([
			new FamilyLastRow($projectId, 'Maria', 'Projekt', 1, 'Aktívna', '#198754'),
		], $query->findLast(FamilyType::PROJECT, 5));
	}
}
