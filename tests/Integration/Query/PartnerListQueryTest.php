<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Company\CompanyListRow;
use App\Model\Query\Company\CompanyListFilter;
use App\Model\Query\Partner\PartnerListQuery;
use App\Model\Table\CountryTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusPartnerTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class PartnerListQueryTest extends DatabaseTestCase
{
	private const int Slovakia = 1;
	private const int Austria = 2;
	private const int StatusFormer = 2;

	protected function setUp(): void
	{
		parent::setUp();

		TestDatabase::insert(StatusPartnerTableMap::TABLE_NAME, ['id' => self::StatusFormer, 'status' => 'Bývalý', 'color' => '#dc3545']);
	}

	public function testRowCarriesTheStoredValuesAndTheirLabels(): void
	{
		$countryId = TestDatabase::createCountry([CountryTableMap::COL_IMAGE => 'de.svg']);
		$id = TestDatabase::createPartner([
			PartnerTableMap::COL_NAME => 'Alfa',
			PartnerTableMap::COL_STATE => $countryId,
			PartnerTableMap::COL_WEB => 'alfa.example.test',
			PartnerTableMap::COL_PHONE => '+421 900 111 222',
			PartnerTableMap::COL_EMAIL => 'Alfa <alfa@example.test>',
			PartnerTableMap::COL_STATUS => self::StatusFormer,
		]);
		// Neither a missing country nor a missing status hides the partner.
		$bareId = TestDatabase::createPartner([PartnerTableMap::COL_STATE => 0, PartnerTableMap::COL_STATUS => 0]);

		// The query hands over what is stored; the template makes links of it.
		self::assertEquals([
			new CompanyListRow($bareId, 'Test partner', '', '', '', 0, '', 0, '', ''),
			new CompanyListRow($id, 'Alfa', 'alfa.example.test', '+421 900 111 222', 'Alfa <alfa@example.test>', $countryId, 'de.svg', self::StatusFormer, 'Bývalý', '#dc3545'),
		], $this->query()->find(new CompanyListFilter()));
	}

	public function testFilterNarrowsActivePartnersAndCountrySortsThemByName(): void
	{
		$zetaId = $this->createPartner('Zeta', self::Austria);
		$alfaId = $this->createPartner('Alfa', self::Austria);
		$slovakId = $this->createPartner('Beta', self::Slovakia);
		$formerId = $this->createPartner('Gama', self::Austria, self::StatusFormer);
		TestDatabase::createPartner([PartnerTableMap::COL_STATE => self::Austria, PartnerTableMap::COL_ACTIVE => 0]);

		self::assertSame([$formerId, $slovakId, $alfaId, $zetaId], $this->findIds(new CompanyListFilter()));
		self::assertSame([$slovakId, $alfaId, $zetaId], $this->findIds(new CompanyListFilter(statusId: 1)));
		self::assertSame([$alfaId, $formerId, $zetaId], $this->findIds(new CompanyListFilter(self::Austria)));
		self::assertSame([$formerId], $this->findIds(new CompanyListFilter(self::Austria, self::StatusFormer)));
		self::assertSame([], $this->findIds(new CompanyListFilter(self::Slovakia, self::StatusFormer)));
	}

	private function createPartner(string $name, int $countryId, int $statusId = 1): int
	{
		return TestDatabase::createPartner([
			PartnerTableMap::COL_NAME => $name,
			PartnerTableMap::COL_STATE => $countryId,
			PartnerTableMap::COL_STATUS => $statusId,
		]);
	}

	/**
	 * @return list<int>
	 */
	private function findIds(CompanyListFilter $filter): array
	{
		return array_map(static fn (CompanyListRow $row): int => $row->id, $this->query()->find($filter));
	}

	private function query(): PartnerListQuery
	{
		return $this->getContainer()->getByType(PartnerListQuery::class);
	}
}
