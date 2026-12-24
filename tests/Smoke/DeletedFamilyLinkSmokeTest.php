<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\TurnusTableMap;
use Dom\Element;
use Dom\HTMLDocument;
use Nette\Application\BadRequestException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * A record of a deleted family keeps the name of the family, but the detail of the family is gone (404),
 * so no page may link to it.
 */
final class DeletedFamilyLinkSmokeTest extends DatabaseTestCase
{
	use PresenterWorkflowTrait;

	private const string Living = 'Zostavajuca';
	private const string Deleted = 'Zmazanova';

	protected function setUp(): void
	{
		parent::setUp();

		$this->loginAs(UserRole::CEO);
	}

	protected function tearDown(): void
	{
		$this->logout();

		parent::tearDown();
	}

	/**
	 * @return array<string, array{string, array<string, string>, int}> page, its parameters, number of rows per family
	 */
	public static function lists(): array
	{
		return [
			'turnuses' => ['Admin:Turnus', [], 1],
			'turnuses of a month' => ['Admin:Turnus', ['action' => 'month', 'year' => date('Y'), 'month' => date('n')], 1],
			'homepage, starts and ends' => ['Admin:Home', [], 2],
			'proposals' => ['Admin:Proposal', [], 1],
			'active tasks' => ['Admin:Todo', [], 1],
			'done tasks' => ['Admin:Todo', ['action' => 'closed'], 1],
			'turnuses of a babysitter' => ['Admin:Babysitter', ['action' => 'update'], 1],
		];
	}

	/**
	 * @param array<string, string> $params
	 */
	#[DataProvider('lists')]
	public function testListLinksOnlyToTheFamilyThatIsNotDeleted(string $presenter, array $params, int $rowsPerFamily): void
	{
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_NAME => 'Eva', OpatrovatelkaTableMap::COL_SURNAME => 'Opatrova']);
		$livingId = $this->createFamilyWithRecords(self::Living, 0, $babysitterId);
		$deletedId = $this->createFamilyWithRecords(self::Deleted, 1, $babysitterId);
		if ($presenter === 'Admin:Babysitter') {
			$params['id'] = (string) $babysitterId;
		}

		$document = $this->renderDocument($presenter, $params);

		self::assertCount($rowsPerFamily, $this->findRows($document, self::Living));
		self::assertCount($rowsPerFamily, $this->findRows($document, self::Deleted));
		self::assertSame($rowsPerFamily, $this->countFamilyLinks($document, $livingId));
		self::assertSame(0, $this->countFamilyLinks($document, $deletedId));
	}

	/**
	 * @return array<string, array{string, int}> page, number of links to the family
	 */
	public static function details(): array
	{
		return [
			'turnus' => ['Admin:Turnus', 1],
			'proposal' => ['Admin:Proposal', 5],
			'task' => ['Admin:Todo', 1],
		];
	}

	#[DataProvider('details')]
	public function testDetailLinksOnlyToTheFamilyThatIsNotDeleted(string $presenter, int $links): void
	{
		foreach ([0 => $links, 1 => 0] as $deleted => $expectedLinks) {
			$familyId = TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => self::Living, FamilyTableMap::COL_DELETED => $deleted]);
			$id = match ($presenter) {
				'Admin:Turnus' => TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $familyId]),
				'Admin:Proposal' => $this->createProposal($familyId, 0),
				'Admin:Todo' => $this->createTodo($familyId, 1),
				default => self::fail('Unknown page ' . $presenter),
			};

			$document = $this->renderDocument($presenter, ['action' => 'update', 'id' => (string) $id]);

			self::assertSame($expectedLinks, $this->countFamilyLinks($document, $familyId), $deleted === 1 ? 'deleted' : 'not deleted');
		}
	}

	public function testStoredDeletedFamilyStaysSelectedInTheTurnusAndTheTask(): void
	{
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => self::Deleted,
			FamilyTableMap::COL_CLIENT_NUMBER => 'KN-9',
			FamilyTableMap::COL_DELETED => 1,
		]);

		foreach ([
			'Admin:Turnus' => [TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $familyId]), 'Zmazanova Maria, KN-9 (zmazaná)'],
			'Admin:Todo' => [$this->createTodo($familyId, 1), 'Zmazanova Maria KN-9 (zmazaná)'],
		] as $presenter => [$id, $label]) {
			$document = $this->renderDocument($presenter, ['action' => 'update', 'id' => (string) $id]);
			$option = $document->querySelector('select[name="familyId"] option[selected]');

			self::assertSame($label, $option?->textContent, $presenter);
		}
	}

	/**
	 * The detail gives a family without a client number the next one, but only when the family can be opened.
	 */
	public function testDetailOfADeletedFamilyIsNotFoundAndChangesNothing(): void
	{
		$families = $this->getDatabase()->table(FamilyTableMap::TABLE_NAME);
		$livingId = TestDatabase::createFamily([FamilyTableMap::COL_CLIENT_NUMBER => '']);
		$deletedId = TestDatabase::createFamily([FamilyTableMap::COL_CLIENT_NUMBER => '', FamilyTableMap::COL_DELETED => 1]);
		$before = $families->get($deletedId)?->toArray();

		$this->renderPresenter('Admin:Family', ['action' => 'update', 'id' => $livingId]);
		try {
			$this->runPresenter('Admin:Family', ['action' => 'update', 'id' => $deletedId]);
			self::fail('The detail of a deleted family must not be available.');
		} catch (BadRequestException $exception) {
			self::assertSame(404, $exception->getCode());
		}

		self::assertSame('KN' . date('y') . '001', $this->getDatabase()->table(FamilyTableMap::TABLE_NAME)->get($livingId)?->{FamilyTableMap::COL_CLIENT_NUMBER});
		self::assertEquals($before, $this->getDatabase()->table(FamilyTableMap::TABLE_NAME)->get($deletedId)?->toArray());
	}

	/** One record of every kind that shows the name of its family. */
	private function createFamilyWithRecords(string $surname, int $deleted, int $babysitterId): int
	{
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => $surname,
			// The monthly list shows only the families from Austria.
			FamilyTableMap::COL_STATE => 2,
			FamilyTableMap::COL_DELETED => $deleted,
		]);
		TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_DATE_FROM => date('Y-m-d'),
			TurnusTableMap::COL_DATE_TO => date('Y-m-d', strtotime('+5 days')),
		]);
		$this->createProposal($familyId, $babysitterId);
		$this->createTodo($familyId, 1);
		$this->createTodo($familyId, 2);

		return $familyId;
	}

	private function createProposal(int $familyId, int $babysitterId): int
	{
		return TestDatabase::insert(FamilyProposalTableMap::TABLE_NAME, [
			FamilyProposalTableMap::COL_FAMILY_ID => $familyId,
			FamilyProposalTableMap::COL_BABYSITTER_ID => $babysitterId,
			FamilyProposalTableMap::COL_STATUS => 1,
			FamilyProposalTableMap::COL_DELETED => 0,
		]);
	}

	private function createTodo(int $familyId, int $status): int
	{
		return TestDatabase::insert(TodoClientTableMap::TABLE_NAME, [
			TodoClientTableMap::COL_FAMILY_ID => $familyId,
			TodoClientTableMap::COL_TITLE => 'Uloha',
			TodoClientTableMap::COL_STATUS => $status,
		]);
	}

	/** @param array<string, string> $params */
	private function renderDocument(string $presenter, array $params): HTMLDocument
	{
		$document = HTMLDocument::createFromString($this->renderPresenter($presenter, $params), LIBXML_NOERROR, 'UTF-8');
		// The side panels of the layout link to the newest families on every page.
		foreach ($document->querySelectorAll('.offcanvas') as $panel) {
			$panel->remove();
		}

		return $document;
	}

	/** @return list<Element> rows of tables with the name of the family */
	private function findRows(HTMLDocument $document, string $surname): array
	{
		$rows = [];
		foreach ($document->querySelectorAll('tbody tr') as $row) {
			if (str_contains($row->textContent ?? '', $surname)) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	private function countFamilyLinks(HTMLDocument $document, int $familyId): int
	{
		$count = 0;
		foreach ($document->querySelectorAll('a[href]') as $link) {
			if (parse_url($link->getAttribute('href') ?? '', PHP_URL_PATH) === '/family/update/' . $familyId) {
				$count++;
			}
		}

		return $count;
	}
}
