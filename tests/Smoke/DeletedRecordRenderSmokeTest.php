<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Dom\Element;
use Dom\HTMLDocument;
use Nette\Application\BadRequestException;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;
use Tests\Support\PHPUnit\QueryCounter;

/**
 * Renders both tabs of the page with deleted records with real rows.
 */
final class DeletedRecordRenderSmokeTest extends DatabaseTestCase
{
	use PresenterWorkflowTrait;
	use QueryCounter;

	private const string Presenter = 'Admin:DeletedRecord';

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

	public function testFamiliesTabShowsWhoDeletedTheRecordAndUnknownAuthor(): void
	{
		$this->createDeletedFamily('Znama', ['type' => 2, 'client_number' => 'KN-1'], '2026-12-22 10:05:00');
		$this->createDeletedFamily('Davna<b>', ['client_number' => 'KN-2']);
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Nezmazana']);

		$html = $this->renderPresenter(self::Presenter);

		self::assertSame([
			['KN-1', 'Znama Maria', 'Projekt', '', 'Aktívna', 'Lucia Mazala', '22.12.2026 10:05', ''],
			['KN-2', 'Davna<b> Maria', 'Rodina', '', 'Aktívna', 'neznáme', 'neznáme', ''],
		], $this->readRows($html, 'deletedFamilies'));
	}

	public function testTurnusTabShowsInvoiceDeletedFamilyAndUnknownAuthor(): void
	{
		$familyId = $this->createDeletedFamily('Zmazana');
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_NAME => 'Eva', OpatrovatelkaTableMap::COL_SURNAME => 'Opatrova']);
		$turnusId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_PREINVOICE_NUMBER => 'PF-7',
			TurnusTableMap::COL_DATE_TO => null,
			TurnusTableMap::COL_DELETED => 1,
		]);

		$rows = $this->readRows($this->renderPresenter(self::Presenter, ['tab' => 'turnus']), 'deletedTurnuses');

		self::assertCount(1, $rows);
		self::assertSame([(string) $turnusId, 'Maria Zmazana (zmazaná)', 'Eva Opatrova', '1.6.2026', ''], array_slice($rows[0], 0, 5));
		self::assertStringContainsString('Predfaktúra PF-7', $rows[0][6]);
		self::assertSame(['neznáme', 'neznáme', 'Najprv obnovte rodinu'], array_slice($rows[0], 7));
	}

	public function testRowsDoNotLinkToTheDetail(): void
	{
		$familyId = $this->createDeletedFamily('Zmazana');
		TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $familyId, TurnusTableMap::COL_DELETED => 1]);

		foreach (['families' => 'deletedFamilies', 'turnus' => 'deletedTurnuses'] as $tab => $tableId) {
			$table = $this->findTable($this->renderPresenter(self::Presenter, ['tab' => $tab]), $tableId);
			self::assertSame(0, $table->querySelectorAll('a')->length, $tab);
		}
	}

	public function testEmptyTabsAreRendered(): void
	{
		self::assertStringContainsString('Žiadna rodina ani projekt nie sú zmazané.', $this->renderPresenter(self::Presenter));
		self::assertStringContainsString('Žiadny turnus nie je zmazaný.', $this->renderPresenter(self::Presenter, ['tab' => 'turnus']));
	}

	public function testUnknownTabIsNotFound(): void
	{
		$this->expectException(BadRequestException::class);
		$this->expectExceptionCode(404);

		$this->runPresenter(self::Presenter, ['tab' => 'sany_users']);
	}

	public function testNumberOfQueriesDoesNotGrowWithRowsAndFiftyRowsFitOnePage(): void
	{
		$familyId = $this->createDeletedFamily('Prva', deletedAt: '2026-12-22 10:00:00');
		TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $familyId, TurnusTableMap::COL_DELETED => 1]);
		// The first render also fills caches.
		$this->renderPresenter(self::Presenter);
		$families = $this->countSelects(fn (): string => $this->renderPresenter(self::Presenter));
		$turnuses = $this->countSelects(fn (): string => $this->renderPresenter(self::Presenter, ['tab' => 'turnus']));

		for ($i = 0; $i < 50; $i++) {
			$familyId = $this->createDeletedFamily('Dalsia ' . $i, deletedAt: '2026-12-21 10:00:00');
			TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $familyId, TurnusTableMap::COL_DELETED => 1]);
		}

		self::assertSame($families, $this->countSelects(fn (): string => $this->renderPresenter(self::Presenter)));
		self::assertSame($turnuses, $this->countSelects(fn (): string => $this->renderPresenter(self::Presenter, ['tab' => 'turnus'])));
		self::assertCount(50, $this->readRows($this->renderPresenter(self::Presenter), 'deletedFamilies'));
		self::assertCount(1, $this->readRows($this->renderPresenter(self::Presenter, ['page' => '2']), 'deletedFamilies'));
		self::assertStringContainsString('href="?tab=turnus&amp;page=2"', $this->renderPresenter(self::Presenter, ['tab' => 'turnus']));
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createDeletedFamily(string $surname, array $overrides = [], ?string $deletedAt = null): int
	{
		$id = TestDatabase::createFamily($overrides + [
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => $surname,
			FamilyTableMap::COL_DELETED => 1,
		]);
		if ($deletedAt !== null) {
			TestDatabase::createChangeLog([
				ChangeLogTableMap::COL_ENTITY_TABLE => FamilyTableMap::TABLE_NAME,
				ChangeLogTableMap::COL_ENTITY_ID => $id,
				ChangeLogTableMap::COL_FIELD_NAME => 'record',
				ChangeLogTableMap::COL_METADATA => '{"action":"deleted"}',
				ChangeLogTableMap::COL_CREATED_AT => $deletedAt,
				ChangeLogTableMap::COL_USER_ID => TestDatabase::createUser([
					UserTableMap::COL_NAME => 'Lucia',
					UserTableMap::COL_SECOND_NAME => 'Mazala',
					UserTableMap::COL_EMAIL => 'lucia.' . $id . '@example.test',
				]),
			]);
		}

		return $id;
	}

	/**
	 * @return list<list<string>> texts of the cells
	 */
	private function readRows(string $html, string $tableId): array
	{
		$rows = [];
		foreach ($this->findTable($html, $tableId)->querySelectorAll('tbody tr') as $row) {
			$cells = [];
			foreach ($row->querySelectorAll('td') as $cell) {
				$cells[] = trim((string) preg_replace('~\s+~u', ' ', $cell->textContent ?? ''));
			}
			$rows[] = $cells;
		}

		return $rows;
	}

	private function findTable(string $html, string $tableId): Element
	{
		$table = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->getElementById($tableId);
		self::assertNotNull($table, 'Missing table ' . $tableId);

		return $table;
	}
}
