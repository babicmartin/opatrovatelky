<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Country\CountryDetail;
use App\Model\Repository\CountryRepository;
use App\Model\Table\CountryTableMap;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class CountryRepositoryTest extends DatabaseTestCase
{
	public function testCountryRepositoryCreatesUpdatesAndMapsActiveRows(): void
	{
		$repository = $this->getContainer()->getByType(CountryRepository::class);
		$countryId = $repository->createEmpty();

		$this->getDatabase()->table(CountryTableMap::TABLE_NAME)->wherePrimary($countryId)->update([
			CountryTableMap::COL_NAME => 'Cesko',
			CountryTableMap::COL_GERMAN => 'Tschechien',
		]);
		$repository->updateImage($countryId, 'cz.png');

		$expected = new CountryDetail($countryId, 'Cesko', 'Tschechien', 'cz.png');

		self::assertEquals($expected, $repository->find($countryId));
		self::assertEquals($expected, $repository->findActive()[0]);
	}

	public function testInactiveCountryIsFoundByIdButNotListed(): void
	{
		$repository = $this->getContainer()->getByType(CountryRepository::class);
		$inactiveId = $repository->createEmpty();
		$activeId = $repository->createEmpty();
		$this->getDatabase()->table(CountryTableMap::TABLE_NAME)->wherePrimary($inactiveId)->update([CountryTableMap::COL_ACTIVE => 0]);

		$ids = array_column($repository->findActive(), 'id');
		self::assertSame($activeId, $ids[0]);
		self::assertNotContains($inactiveId, $ids);
		self::assertSame($inactiveId, $repository->find($inactiveId)?->id);
		self::assertNull($repository->find(999_999));
	}
}
