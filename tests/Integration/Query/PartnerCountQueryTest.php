<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Stats\PartnerFamilyCount;
use App\Model\Enum\Family\FamilyType;
use App\Model\Query\Partner\PartnerCountQuery;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\PartnerTableMap;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class PartnerCountQueryTest extends DatabaseTestCase
{
	public function testEveryPartnerIsListedFromTheNewestWithTheNumberOfActiveFamilies(): void
	{
		$olderId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'S rodinou']);
		$newerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Bez rodiny']);
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => $olderId]);
		// Neither a project nor a deleted family nor a family of another status counts.
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => $olderId, FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value]);
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => $newerId, FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value]);
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => $olderId, FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => $newerId, FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => $olderId, FamilyTableMap::COL_STATUS => 2]);

		self::assertEquals([
			new PartnerFamilyCount($newerId, 'Bez rodiny', 0),
			new PartnerFamilyCount($olderId, 'S rodinou', 1),
		], $this->getContainer()->getByType(PartnerCountQuery::class)->countActiveFamilies());
	}
}
