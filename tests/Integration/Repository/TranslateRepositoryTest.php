<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Translation\TranslationRow;
use App\Model\Repository\TranslateRepository;
use App\Model\Table\TranslateTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class TranslateRepositoryTest extends DatabaseTestCase
{
	public function testFindRowsMapsAndOrdersByIdDesc(): void
	{
		$repository = $this->getContainer()->getByType(TranslateRepository::class);
		$firstId = TestDatabase::insert(TranslateTableMap::TABLE_NAME, [
			TranslateTableMap::COL_SLOVAK => 'Dobrý deň',
			TranslateTableMap::COL_GERMAN => 'Guten Tag',
		]);
		$secondId = TestDatabase::insert(TranslateTableMap::TABLE_NAME, [
			TranslateTableMap::COL_SLOVAK => 'Ďakujem',
			TranslateTableMap::COL_GERMAN => '',
		]);

		$rows = $repository->findRows();

		self::assertEquals([
			new TranslationRow($secondId, 'Ďakujem', ''),
			new TranslationRow($firstId, 'Dobrý deň', 'Guten Tag'),
		], $rows);
	}
}
