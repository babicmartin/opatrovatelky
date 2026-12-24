<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Company\CompanyListRow;
use App\Model\Enum\Company\CompanyType;
use App\Model\Query\Company\CompanyListFilter;
use App\Model\Query\Company\CompanyListQuery;
use App\Model\Table\CountryTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusPartnerTableMap;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

/**
 * Partners and agencies have the same columns, so PartnerTableMap describes an agency as well.
 */
final class CompanyListQueryTest extends DatabaseTestCase
{
	private const int Slovakia = 1;
	private const int Germany = 2;
	private const int StatusFormer = 2;

	protected function setUp(): void
	{
		parent::setUp();

		TestDatabase::insert(StatusPartnerTableMap::TABLE_NAME, ['id' => self::StatusFormer, 'status' => 'Bývalý', 'color' => '#dc3545']);
	}

	/**
	 * @return iterable<string, array{CompanyType}>
	 */
	public static function types(): iterable
	{
		yield 'partner' => [CompanyType::PARTNER];
		yield 'agency' => [CompanyType::AGENCY];
	}

	#[DataProvider('types')]
	public function testRowCarriesTheStoredValuesAndTheirLabels(CompanyType $type): void
	{
		$countryId = TestDatabase::createCountry([CountryTableMap::COL_IMAGE => 'de.svg']);
		$id = $this->create($type, [
			PartnerTableMap::COL_NAME => 'Alfa',
			PartnerTableMap::COL_STATE => $countryId,
			PartnerTableMap::COL_WEB => 'alfa.example.test',
			PartnerTableMap::COL_PHONE => '+421 900 111 222',
			PartnerTableMap::COL_EMAIL => 'Alfa <alfa@example.test>',
			PartnerTableMap::COL_STATUS => self::StatusFormer,
		]);
		// Neither a missing country nor a missing status hides the company.
		$bareId = $this->create($type, [
			PartnerTableMap::COL_NAME => 'Bez údajov',
			PartnerTableMap::COL_STATE => 0,
			PartnerTableMap::COL_STATUS => 0,
		]);

		// The query hands over what is stored; the template makes links of it.
		self::assertEquals([
			new CompanyListRow($bareId, 'Bez údajov', '', '', '', 0, '', 0, '', ''),
			new CompanyListRow($id, 'Alfa', 'alfa.example.test', '+421 900 111 222', 'Alfa <alfa@example.test>', $countryId, 'de.svg', self::StatusFormer, 'Bývalý', '#dc3545'),
		], $this->query()->find($type, new CompanyListFilter()));
	}

	#[DataProvider('types')]
	public function testFilterNarrowsActiveOnesAndCountrySortsThemByName(CompanyType $type): void
	{
		$create = fn (string $name, int $countryId, int $statusId = 1, int $active = 1): int => $this->create($type, [
			PartnerTableMap::COL_NAME => $name,
			PartnerTableMap::COL_STATE => $countryId,
			PartnerTableMap::COL_STATUS => $statusId,
			PartnerTableMap::COL_ACTIVE => $active,
		]);
		$zetaId = $create('Zeta', self::Germany);
		$alfaId = $create('Alfa', self::Germany);
		$slovakId = $create('Beta', self::Slovakia);
		$formerId = $create('Gama', self::Germany, self::StatusFormer);
		$create('Delta', self::Germany, active: 0);

		$find = fn (?int $countryId = null, ?int $statusId = null): array
			=> $this->ids($this->query()->find($type, new CompanyListFilter($countryId, $statusId)));

		self::assertSame([$formerId, $slovakId, $alfaId, $zetaId], $find());
		self::assertSame([$slovakId, $alfaId, $zetaId], $find(statusId: 1));
		self::assertSame([$alfaId, $formerId, $zetaId], $find(self::Germany));
		self::assertSame([$formerId], $find(self::Germany, self::StatusFormer));
		self::assertSame([], $find(self::Slovakia, self::StatusFormer));
	}

	#[DataProvider('types')]
	public function testSearchFindsActiveOnesByNameOrContactPersonSortedByName(CompanyType $type): void
	{
		$create = fn (string $name, string $personSurname, int $active = 1): int => $this->create($type, [
			PartnerTableMap::COL_NAME => $name,
			PartnerTableMap::COL_PERSON_SURNAME => $personSurname,
			PartnerTableMap::COL_ACTIVE => $active,
		]);
		$byPersonId = $create('Zeta', 'Novák');
		$byNameId = $create('Novákova firma', '');
		$create('Alfa', 'Horváth');
		$create('Novák zrušený', 'Novák', active: 0);

		self::assertSame([$byNameId, $byPersonId], $this->ids($this->query()->search($type, 'nová')));
		self::assertSame([], $this->ids($this->query()->search($type, 'neexistuje')));
	}

	public function testTypesDoNotMix(): void
	{
		$partnerId = $this->create(CompanyType::PARTNER, [PartnerTableMap::COL_NAME => 'Spoločný názov P']);
		$this->create(CompanyType::AGENCY, [PartnerTableMap::COL_NAME => 'Iná agentúra']);
		$agencyId = $this->create(CompanyType::AGENCY, [PartnerTableMap::COL_NAME => 'Spoločný názov A']);

		$partners = $this->query()->search(CompanyType::PARTNER, 'Spoločný');
		$agencies = $this->query()->search(CompanyType::AGENCY, 'Spoločný');

		self::assertSame([[$partnerId, 'Spoločný názov P']], array_map(static fn (CompanyListRow $row): array => [$row->id, $row->name], $partners));
		self::assertSame([[$agencyId, 'Spoločný názov A']], array_map(static fn (CompanyListRow $row): array => [$row->id, $row->name], $agencies));
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function create(CompanyType $type, array $values): int
	{
		return match ($type) {
			CompanyType::PARTNER => TestDatabase::createPartner($values),
			CompanyType::AGENCY => TestDatabase::createAgency($values),
		};
	}

	/**
	 * @param list<CompanyListRow> $rows
	 * @return list<int>
	 */
	private function ids(array $rows): array
	{
		return array_map(static fn (CompanyListRow $row): int => $row->id, $rows);
	}

	private function query(): CompanyListQuery
	{
		return $this->getContainer()->getByType(CompanyListQuery::class);
	}
}
