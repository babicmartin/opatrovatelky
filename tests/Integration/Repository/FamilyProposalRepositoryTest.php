<?php declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Model\DTO\Proposal\ProposalDetail;
use App\Model\Repository\FamilyProposalRepository;
use App\Model\Table\FamilyProposalTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;

final class FamilyProposalRepositoryTest extends DatabaseTestCase
{
	private FamilyProposalRepository $repository;

	protected function setUp(): void
	{
		parent::setUp();

		$this->repository = $this->getContainer()->getByType(FamilyProposalRepository::class);
	}

	public function testDetailHasEveryValueOfTheProposal(): void
	{
		$id = $this->createProposal([
			FamilyProposalTableMap::COL_FAMILY_ID => 31,
			FamilyProposalTableMap::COL_BABYSITTER_ID => 32,
			FamilyProposalTableMap::COL_STATUS => 2,
			FamilyProposalTableMap::COL_DATE_PROPOSAL_SENDED => '2026-07-20',
			FamilyProposalTableMap::COL_DATE_STARTING_WORK => '2026-08-01',
			FamilyProposalTableMap::COL_NOTICE => 'Proposal notice',
		]);
		$bareId = $this->createProposal();

		self::assertEquals(
			new ProposalDetail(
				id: $id,
				familyId: 31,
				babysitterId: 32,
				statusId: 2,
				dateSent: new DateTimeImmutable('2026-07-20'),
				dateStart: new DateTimeImmutable('2026-08-01'),
				notice: 'Proposal notice',
			),
			$this->repository->find($id),
		);
		self::assertEquals(new ProposalDetail($bareId, 0, 0, 0, null, null, ''), $this->repository->find($bareId));
	}

	public function testDeletedAndUnknownProposalIsNotFound(): void
	{
		self::assertNull($this->repository->find($this->createProposal([FamilyProposalTableMap::COL_DELETED => 1])));
		self::assertNull($this->repository->find(999_999));
	}

	public function testNewProposalBelongsToItsFamilyAndAuthorAndIsCreatedToday(): void
	{
		$familyId = TestDatabase::createFamily();

		$id = $this->repository->createForFamily($familyId, 71);

		$row = $this->getDatabase()->table(FamilyProposalTableMap::TABLE_NAME)->get($id);
		self::assertNotNull($row);
		self::assertSame($familyId, (int) $row->{FamilyProposalTableMap::COL_FAMILY_ID});
		self::assertSame(71, (int) $row->{FamilyProposalTableMap::COL_USER_CREATED});
		self::assertSame(date('Y-m-d'), $row->{FamilyProposalTableMap::COL_DATE_CREATED}->format('Y-m-d'));
		self::assertSame($id, $this->repository->find($id)?->id);
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createProposal(array $values = []): int
	{
		return TestDatabase::insert(FamilyProposalTableMap::TABLE_NAME, $values + [FamilyProposalTableMap::COL_DELETED => 0]);
	}
}
