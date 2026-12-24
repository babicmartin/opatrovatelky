<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Proposal\ProposalListRow;
use App\Model\Query\PageRequest;
use App\Model\Query\Proposal\ProposalListQuery;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusProposalTableMap;
use App\Model\Table\UserTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class ProposalListQueryTest extends DatabaseTestCase
{
	private const int Accepted = 1;

	private ProposalListQuery $query;

	protected function setUp(): void
	{
		parent::setUp();

		$this->query = $this->getContainer()->getByType(ProposalListQuery::class);
	}

	public function testRowHasEveryValueOfTheProposal(): void
	{
		$this->getDatabase()->table(StatusProposalTableMap::TABLE_NAME)->get(self::Accepted)?->update([
			StatusProposalTableMap::COL_STATUS => 'Akceptovaná',
			StatusProposalTableMap::COL_COLOR => 'green',
		]);
		$partnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner s.r.o.']);
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Proposal',
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_DELETED => 1,
		]);
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_NAME => 'Anna', OpatrovatelkaTableMap::COL_SURNAME => 'Care']);
		$userId = TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'proposal.user@example.test',
			UserTableMap::COL_ACRONYM => 'PR',
			UserTableMap::COL_COLOR => 'red;zoom:9',
		]);
		$bareId = $this->createProposal();
		$id = $this->createProposal([
			FamilyProposalTableMap::COL_FAMILY_ID => $familyId,
			FamilyProposalTableMap::COL_BABYSITTER_ID => $babysitterId,
			FamilyProposalTableMap::COL_STATUS => self::Accepted,
			FamilyProposalTableMap::COL_DATE_PROPOSAL_SENDED => '2026-07-20',
			FamilyProposalTableMap::COL_DATE_STARTING_WORK => '2026-08-01',
			FamilyProposalTableMap::COL_USER_CREATED => $userId,
		]);

		$result = $this->query->find(new PageRequest(1, 50));

		self::assertSame(2, $result->totalCount);
		self::assertEquals([
			new ProposalListRow(
				id: $id,
				statusLabel: 'Akceptovaná',
				statusColor: 'green',
				dateSent: new DateTimeImmutable('2026-07-20'),
				dateStart: new DateTimeImmutable('2026-08-01'),
				familyId: $familyId,
				familyName: 'Maria Proposal',
				isFamilyDeleted: true,
				babysitterId: $babysitterId,
				babysitterName: 'Anna Care',
				userAcronym: 'PR',
				userColor: 'red;zoom:9',
				partnerId: $partnerId,
				partnerName: 'Partner s.r.o.',
			),
			new ProposalListRow($bareId, '', '', null, null, 0, '', false, 0, '', '', '', 0, ''),
		], $result->items);
	}

	public function testPagesLeaveOutDeletedProposals(): void
	{
		$ids = [];
		foreach (range(1, 5) as $number) {
			$ids[] = $this->createProposal();
			$this->createProposal([FamilyProposalTableMap::COL_DELETED => 1]);
		}
		$ids = array_reverse($ids);

		foreach ([1 => [$ids[0], $ids[1]], 2 => [$ids[2], $ids[3]], 3 => [$ids[4]], 99 => [$ids[4]]] as $page => $expected) {
			$result = $this->query->find(new PageRequest($page, 2));

			self::assertSame(5, $result->totalCount);
			self::assertSame($expected, array_column($result->items, 'id'), 'page ' . $page);
		}
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createProposal(array $values = []): int
	{
		return TestDatabase::insert(FamilyProposalTableMap::TABLE_NAME, $values + [FamilyProposalTableMap::COL_DELETED => 0]);
	}
}
