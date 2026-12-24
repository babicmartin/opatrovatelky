<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Proposal\RelatedProposalRow;
use App\Model\Query\Proposal\RelatedProposalQuery;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusProposalTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class RelatedProposalQueryTest extends DatabaseTestCase
{
	private const int Accepted = 1;

	public function testFamilyHasItsOwnProposalsAndTheNewestIsFirst(): void
	{
		$this->getDatabase()->table(StatusProposalTableMap::TABLE_NAME)->get(self::Accepted)?->update([
			StatusProposalTableMap::COL_STATUS => 'Akceptovaná',
			StatusProposalTableMap::COL_COLOR => 'green',
		]);
		$familyId = TestDatabase::createFamily();
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_NAME => 'Anna', OpatrovatelkaTableMap::COL_SURNAME => 'Care']);
		$bareId = $this->createProposal($familyId);
		$id = $this->createProposal($familyId, [
			FamilyProposalTableMap::COL_BABYSITTER_ID => $babysitterId,
			FamilyProposalTableMap::COL_STATUS => self::Accepted,
			FamilyProposalTableMap::COL_DATE_PROPOSAL_SENDED => '2026-07-20',
			FamilyProposalTableMap::COL_DATE_STARTING_WORK => '2026-08-01',
			FamilyProposalTableMap::COL_NOTICE => 'Proposal notice',
		]);
		$this->createProposal($familyId, [FamilyProposalTableMap::COL_DELETED => 1]);
		$this->createProposal(TestDatabase::createFamily());

		$query = $this->getContainer()->getByType(RelatedProposalQuery::class);

		self::assertEquals([
			new RelatedProposalRow(
				id: $id,
				statusLabel: 'Akceptovaná',
				statusColor: 'green',
				dateSent: new DateTimeImmutable('2026-07-20'),
				dateStart: new DateTimeImmutable('2026-08-01'),
				babysitterId: $babysitterId,
				babysitterName: 'Anna Care',
				notice: 'Proposal notice',
			),
			new RelatedProposalRow($bareId, '', '', null, null, 0, '', ''),
		], $query->findForFamily($familyId));
		self::assertSame([], $query->findForFamily(999_999));
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createProposal(int $familyId, array $values = []): int
	{
		return TestDatabase::insert(FamilyProposalTableMap::TABLE_NAME, $values + [
			FamilyProposalTableMap::COL_FAMILY_ID => $familyId,
			FamilyProposalTableMap::COL_DELETED => 0,
		]);
	}
}
