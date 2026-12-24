<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusProposalTableMap;
use App\Model\Table\UserTableMap;
use Dom\Element;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\RedirectResponse;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\DeniedResourcesTrait;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;
use Tests\Support\PHPUnit\QueryCounter;

/**
 * Renders the list and the detail of proposals with real rows; the tab of a family is in FamilyRenderSmokeTest.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class ProposalRenderSmokeTest extends DatabaseTestCase
{
	use DeniedResourcesTrait;
	use HtmlReader;
	use PresenterWorkflowTrait;
	use QueryCounter;

	private const int Accepted = 1;
	private const int Rejected = 2;
	private const int WithoutColor = 3;

	protected function setUp(): void
	{
		parent::setUp();

		$statuses = $this->getDatabase()->table(StatusProposalTableMap::TABLE_NAME);
		$statuses->get(self::Accepted)?->update([StatusProposalTableMap::COL_STATUS => 'Akceptovaná', StatusProposalTableMap::COL_COLOR => 'green']);
		$statuses->insert([
			['id' => self::Rejected, StatusProposalTableMap::COL_STATUS => 'Neakceptovaná', StatusProposalTableMap::COL_COLOR => 'red'],
			['id' => self::WithoutColor, StatusProposalTableMap::COL_STATUS => 'Nová sila', StatusProposalTableMap::COL_COLOR => null],
		]);

		$this->loginAs(UserRole::DEALER_JUNIOR);
	}

	protected function tearDown(): void
	{
		$this->logout();

		parent::tearDown();
	}

	public function testListShowsTheNewestProposalFirst(): void
	{
		$partnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner & spol.']);
		$familyId = $this->createFamily('Rodinná & syn', [FamilyTableMap::COL_PARTNER_ID => $partnerId]);
		$babysitterId = $this->createBabysitter('Opatrovná');
		$bareId = $this->createProposal();
		$deletedFamilyId = $this->createProposal([
			FamilyProposalTableMap::COL_FAMILY_ID => $this->createFamily('Zmazaná', [FamilyTableMap::COL_DELETED => 1]),
			FamilyProposalTableMap::COL_STATUS => self::WithoutColor,
			FamilyProposalTableMap::COL_USER_CREATED => $this->createUser('BF', ''),
		]);
		$this->createProposal([FamilyProposalTableMap::COL_DELETED => 1]);
		$fullId = $this->createProposal([
			FamilyProposalTableMap::COL_FAMILY_ID => $familyId,
			FamilyProposalTableMap::COL_BABYSITTER_ID => $babysitterId,
			FamilyProposalTableMap::COL_STATUS => self::Rejected,
			FamilyProposalTableMap::COL_DATE_PROPOSAL_SENDED => '2026-04-05',
			FamilyProposalTableMap::COL_DATE_STARTING_WORK => '2026-05-16',
			FamilyProposalTableMap::COL_USER_CREATED => $this->createUser('JS', '#456789'),
		]);

		self::assertSame([
			[
				'Neakceptovaná', 'red', '5.4.2026', '16.5.2026', 'Mária Rodinná & syn', '/family/update/' . $familyId,
				'Anna Opatrovná', '/babysitter/update/' . $babysitterId, 'JS', '#456789',
				'Partner & spol.', '/partner/update/' . $partnerId, '/proposal/update/' . $fullId,
			],
			['Nová sila', null, '', '', 'Mária Zmazaná', null, '', null, 'BF', null, '', null, '/proposal/update/' . $deletedFamilyId],
			['', null, '', '', '', null, '', null, '', null, '', null, '/proposal/update/' . $bareId],
		], $this->readList($this->renderList()));
	}

	public function testPagesLeaveOutDeletedProposalsAndThePageAfterTheLastOneShowsTheLast(): void
	{
		$rows = [];
		foreach (range(1, 60) as $id) {
			$rows[] = ['id' => $id, FamilyProposalTableMap::COL_FAMILY_ID => 0, FamilyProposalTableMap::COL_DELETED => $id > 52 ? 1 : 0];
		}
		$this->getDatabase()->table(FamilyProposalTableMap::TABLE_NAME)->insert($rows);

		$first = $this->renderList();
		self::assertSame(range(52, 3), $this->readIds($first));
		self::assertSame([['«', null], ['1', null], ['2', '?page=2'], ['»', '?page=2']], $this->readPages($first));
		self::assertCount(50, $this->readIds($this->renderList(0)));

		foreach ([2, 99] as $page) {
			$last = $this->renderList($page);
			self::assertSame([2, 1], $this->readIds($last));
			self::assertSame([['«', '?page=1'], ['1', '?page=1'], ['2', null], ['»', null]], $this->readPages($last));
		}
	}

	public function testEmptyListSaysSo(): void
	{
		$document = $this->renderList(3);

		self::assertSame('Žiadne návrhy.', $this->text($this->findTable($document)->querySelector('tbody')));
		self::assertSame([], $this->readPages($document));
	}

	public function testDetailFillsItsForm(): void
	{
		// Every field has its own value, so two swapped ones do not go unnoticed.
		$id = $this->createProposal([
			FamilyProposalTableMap::COL_FAMILY_ID => $this->createFamily('Rodinná', ['id' => 31]),
			FamilyProposalTableMap::COL_BABYSITTER_ID => $this->createBabysitter('Opatrovná', ['id' => 32]),
			FamilyProposalTableMap::COL_STATUS => self::Rejected,
			FamilyProposalTableMap::COL_DATE_PROPOSAL_SENDED => '2026-04-05',
			FamilyProposalTableMap::COL_DATE_STARTING_WORK => '2026-05-16',
			FamilyProposalTableMap::COL_NOTICE => "Chce Annu & nikoho\niného <b>",
		]);

		$document = $this->renderDetail($id);

		self::assertSame([
			'id' => (string) $id,
			'status' => (string) self::Rejected,
			'babysitterId' => '32',
			'dateStartingWork' => '16.05.2026',
			'dateProposalSended' => '05.04.2026',
			'notice' => "Chce Annu & nikoho\niného <b>",
		], $this->readForm($document, 'proposalUpdateForm'));
		self::assertSame([
			['Úvod', '/family/update/31?tab=main'],
			['Základné informácie', '/family/update/31?tab=info'],
			['Návrhy', '/family/update/31?tab=proposals'],
			['Zmluvy', '/family/update/31?tab=contracts'],
			['Objednávky', '/family/update/31?tab=orders'],
		], $this->readFamilyLinks($document));
	}

	public function testDetailWithoutValuesHasEmptyFieldsAndNoFamily(): void
	{
		$id = $this->createProposal();

		$document = $this->renderDetail($id);

		self::assertSame([
			'id' => (string) $id,
			'status' => '0',
			'babysitterId' => '0',
			'dateStartingWork' => '',
			'dateProposalSended' => '',
			'notice' => '',
		], $this->readForm($document, 'proposalUpdateForm'));
		self::assertSame([], $this->readFamilyLinks($document));
	}

	public function testDetailLinksToTheFamilyOnlyWhenItMayBeOpened(): void
	{
		$id = $this->createProposal([FamilyProposalTableMap::COL_FAMILY_ID => $this->createFamily('Rodinná')]);
		$deletedId = $this->createProposal([FamilyProposalTableMap::COL_FAMILY_ID => $this->createFamily('Zmazaná', [FamilyTableMap::COL_DELETED => 1])]);

		self::assertCount(5, $this->readFamilyLinks($this->renderDetail($id)));
		self::assertSame([], $this->readFamilyLinks($this->renderDetail($deletedId)));
		$this->withoutResources(UserRole::DEALER_JUNIOR, [Resource::FAMILY], function () use ($id): void {
			self::assertSame([], $this->readFamilyLinks($this->renderDetail($id)));
		});
	}

	public function testDeletedAndUnknownProposalIsNotFound(): void
	{
		foreach ([$this->createProposal([FamilyProposalTableMap::COL_DELETED => 1]), 999999, 0] as $id) {
			$this->assertRefused(['action' => 'update', 'id' => $id], 404);
		}
	}

	public function testRoleWithoutTheModuleOpensNoPageOfProposals(): void
	{
		$id = $this->createProposal();

		$this->withoutResources(UserRole::DEALER_JUNIOR, [Resource::PROPOSAL], function () use ($id): void {
			$this->assertRefused([], 403);
			$this->assertRefused(['action' => 'update', 'id' => $id], 403);
		});
	}

	public function testGuestOpensNoPageOfProposals(): void
	{
		$id = $this->createProposal();
		$this->logout();

		foreach ([[], ['action' => 'update', 'id' => $id]] as $params) {
			$response = $this->runPresenter('Admin:Proposal', $params);

			self::assertInstanceOf(RedirectResponse::class, $response);
			self::assertSame('/login/', parse_url($response->getUrl(), PHP_URL_PATH));
		}
	}

	public function testMoreRowsDoNotNeedMoreQueries(): void
	{
		$userId = $this->createUser('JS', 'blue');
		$partnerId = TestDatabase::createPartner();
		$createRow = fn (): int => $this->createProposal([
			FamilyProposalTableMap::COL_FAMILY_ID => $this->createFamily('Rodinná', [FamilyTableMap::COL_PARTNER_ID => $partnerId]),
			FamilyProposalTableMap::COL_BABYSITTER_ID => $this->createBabysitter('Opatrovná'),
			FamilyProposalTableMap::COL_USER_CREATED => $userId,
			FamilyProposalTableMap::COL_STATUS => self::Accepted,
		]);
		$count = fn (): int => $this->countSelects(fn (): Element => $this->renderList());

		$createRow();
		// The first rendering also finds out which columns the Explorer needs.
		$count();
		$before = $count();
		$createRow();
		$createRow();

		self::assertSame($before, $count());
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createProposal(array $values = []): int
	{
		return TestDatabase::insert(FamilyProposalTableMap::TABLE_NAME, $values + [FamilyProposalTableMap::COL_DELETED => 0]);
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createFamily(string $surname, array $values = []): int
	{
		return TestDatabase::createFamily($values + [FamilyTableMap::COL_NAME => 'Mária', FamilyTableMap::COL_SURNAME => $surname]);
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createBabysitter(string $surname, array $values = []): int
	{
		return TestDatabase::createBabysitter($values + [OpatrovatelkaTableMap::COL_SURNAME => $surname]);
	}

	private function createUser(string $acronym, string $color): int
	{
		return TestDatabase::createUser([
			UserTableMap::COL_EMAIL => strtolower($acronym) . '@example.test',
			UserTableMap::COL_ACRONYM => $acronym,
			UserTableMap::COL_COLOR => $color,
		]);
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function assertRefused(array $params, int $code): void
	{
		try {
			$this->runPresenter('Admin:Proposal', $params);
			self::fail('The page must be refused.');
		} catch (BadRequestException $exception) {
			self::assertSame($code, $exception->getCode());
		}
	}

	private function renderList(?int $page = null): Element
	{
		return $this->renderDocument('Admin:Proposal', $page === null ? [] : ['page' => $page]);
	}

	private function renderDetail(int $id): Element
	{
		return $this->renderDocument('Admin:Proposal', ['action' => 'update', 'id' => $id]);
	}

	private function findTable(Element $document): Element
	{
		foreach ($this->findAll($document, '.tableone') as $table) {
			if ($this->text($table->querySelector('.tableone-title')) === 'Návrhy opatrovateliek') {
				return $table;
			}
		}

		self::fail('The table of proposals is missing.');
	}

	/**
	 * @return list<int>
	 */
	private function readIds(Element $document): array
	{
		return array_map(
			static fn (Element $button): int => (int) basename((string) $button->getAttribute('href')),
			$this->findAll($this->findTable($document), 'tbody a.btn'),
		);
	}

	/**
	 * @return list<list<string|null>> status and its colour, sent, start, family and link, babysitter and link,
	 *     user and colour, partner and link, link to the proposal
	 */
	private function readList(Element $document): array
	{
		return array_map(function (Element $row): array {
			[$status, $sent, $start, $family, $babysitter, $user, $partner, $button] = $this->findAll($row, 'td');

			return [
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
				$this->text($sent),
				$this->text($start),
				$this->text($family),
				$this->readLink($family),
				$this->text($babysitter),
				$this->readLink($babysitter),
				$this->text($user),
				$this->readColor($user->querySelector('.badge')),
				$this->text($partner),
				$this->readLink($partner),
				$this->readLink($button),
			];
		}, $this->findAll($this->findTable($document), 'tbody tr'));
	}

	/**
	 * @return list<array{string, string|null}> label and address of the buttons that lead to the family
	 */
	private function readFamilyLinks(Element $document): array
	{
		return array_map(
			fn (Element $link): array => [$this->text($link), $link->getAttribute('href')],
			$this->findAll($document, 'a.btn[href^="/family/update/"]'),
		);
	}
}
