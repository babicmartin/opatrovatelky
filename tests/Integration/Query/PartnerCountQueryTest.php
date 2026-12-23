<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Stats\PartnerFamilyCount;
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
		// Today's behaviour: a deleted family counts, a family of another status does not.
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => $olderId, FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => $olderId, FamilyTableMap::COL_STATUS => 2]);

		self::assertEquals([
			new PartnerFamilyCount($newerId, 'Bez rodiny', 0),
			new PartnerFamilyCount($olderId, 'S rodinou', 2),
		], $this->getContainer()->getByType(PartnerCountQuery::class)->countActiveFamilies());
	}
}
