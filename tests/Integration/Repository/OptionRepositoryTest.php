<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\Enum\Codelist\Codelist;
use App\Model\Repository\OptionRepository;
use App\Model\Table\AgencyTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class OptionRepositoryTest extends DatabaseTestCase
{
	/**
	 * Every case names an existing table, label and order; the empty choice is only added in front.
	 */
	public function testEveryCodelistCanBeRead(): void
	{
		$repository = $this->repository();

		foreach (Codelist::cases() as $codelist) {
			$options = $repository->findOptions($codelist);

			self::assertArrayNotHasKey(0, $options, $codelist->name);
			self::assertSame([0 => '---'] + $options, $repository->findOptions($codelist, withEmpty: true), $codelist->name);
		}
	}

	public function testOptionsAreLabelledAndOrdered(): void
	{
		$secondId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Zeta']);
		$firstId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Alfa']);
		$repository = $this->repository();

		self::assertSame([$firstId => 'Alfa', $secondId => 'Zeta'], $repository->findOptions(Codelist::AGENCY));
		self::assertSame([2 => 'Nemecko', 1 => 'Slovensko'], $repository->findOptions(Codelist::COUNTRY));
		self::assertSame([1 => 'Aktívny', 2 => 'Neaktívny'], $repository->findOptions(Codelist::USER_ACTIVITY));
		self::assertSame([1 => 'Vybavené'], $repository->findOptions(Codelist::DOCUMENT_A1_STATUS));
	}

	private function repository(): OptionRepository
	{
		return $this->getContainer()->getByType(OptionRepository::class);
	}
}
