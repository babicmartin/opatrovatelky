<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\FileTableMap;
use App\Model\Table\UserTableMap;
use Dom\Element;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;
use Tests\Support\PHPUnit\QueryCounter;

/**
 * Renders the documents of every module with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class DocumentRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;
	use QueryCounter;

	private int $userId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->userId = TestDatabase::createUser([
			UserTableMap::COL_ACRONYM => 'NH',
			UserTableMap::COL_COLOR => '#112233',
			UserTableMap::COL_EMAIL => 'uploader@example.test',
		]);
		$this->loginAs(UserRole::ADMIN);
	}

	protected function tearDown(): void
	{
		$this->logout();

		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{string, string, string, string, string, string, bool}>
	 *     presenter, tab, component, folder, class of the row form, heading, has a status
	 */
	public static function modules(): iterable
	{
		yield 'babysitter' => ['Babysitter', 'documents', 'babysitterDocuments', 'babysitters', 'babysitter-document-form', 'Dokumenty', true];
		yield 'family contracts' => ['Family', 'contracts', 'familyContractsDocuments', 'families-orders', 'family-document-form', 'Zmluvy', true];
		yield 'family orders' => ['Family', 'orders', 'familyOrdersDocuments', 'families-contracts', 'family-document-form', 'Objednávky', true];
		yield 'partner' => ['Partner', '', 'partnerDocuments', 'partners', 'partner-document-form', 'Dokumenty', true];
		yield 'agency' => ['Agency', '', 'agencyDocuments', 'agencies', 'agency-document-form', 'Dokumenty', true];
		yield 'turnus' => ['Turnus', '', 'turnusDocuments', 'turnus', 'turnus-document-form', 'A1 - dokumenty', false];
	}

	#[DataProvider('modules')]
	public function testDocumentsOfTheRecord(
		string $presenter,
		string $tab,
		string $component,
		string $folder,
		string $formClass,
		string $heading,
		bool $hasStatus,
	): void {
		$ownerId = $this->createOwner($presenter);
		$fullId = TestDatabase::createFile([
			FileTableMap::COL_DIR => $folder . '/' . $ownerId,
			FileTableMap::COL_NAME => 'zmluva.pdf',
			FileTableMap::COL_TYPE => 'pdf',
			FileTableMap::COL_USER => $this->userId,
			FileTableMap::COL_UPLOAD => '2026-06-05 14:30:00',
			FileTableMap::COL_NOTICE => 'Poznámka & "úvodzovky"',
			FileTableMap::COL_VALID_FROM => '2026-06-01',
			FileTableMap::COL_VALID_TO => '2026-06-30',
			FileTableMap::COL_STATUS => 1,
		]);
		$bareId = TestDatabase::createFile([
			FileTableMap::COL_DIR => $folder . '/' . $ownerId,
			FileTableMap::COL_NAME => 'bez-udajov.docx',
			FileTableMap::COL_TYPE => 'docs',
			FileTableMap::COL_USER => 999_999,
			// The column has no NULL, an unknown time is the zero date.
			FileTableMap::COL_UPLOAD => '0000-00-00 00:00:00',
			FileTableMap::COL_STATUS => 0,
		]);
		TestDatabase::createFile([FileTableMap::COL_DIR => $folder . '/' . $ownerId, FileTableMap::COL_ACTIVE => 0]);
		TestDatabase::createFile([FileTableMap::COL_DIR => $folder . '/' . ($ownerId + 1)]);

		$box = $this->renderDocuments($presenter, $tab, $ownerId, $component);

		self::assertSame($heading, $this->text($box->querySelector('h3')));
		self::assertSame([
			[
				'link' => $component . '-id=' . $bareId,
				'icon' => 'docs.png',
				'id' => (string) $bareId,
				'class' => $formClass . ' js-autosave-form',
				'label' => 'Nahraté',
				'notice' => '',
				'validFrom' => '',
				'validTo' => '',
				'status' => $hasStatus ? '0' : null,
				'user' => '',
				'color' => null,
				'delete' => 'frm-' . $component . '-deleteForm-' . $bareId,
			],
			[
				'link' => $component . '-id=' . $fullId,
				'icon' => 'pdf.png',
				'id' => (string) $fullId,
				'class' => $formClass . ' js-autosave-form',
				'label' => 'Nahraté 05.06.2026 o 14:30',
				'notice' => 'Poznámka & "úvodzovky"',
				'validFrom' => '01.06.2026',
				'validTo' => '30.06.2026',
				'status' => $hasStatus ? '1' : null,
				'user' => 'NH',
				'color' => '#112233',
				'delete' => 'frm-' . $component . '-deleteForm-' . $fullId,
			],
		], $this->readDocuments($box, $component));
	}

	/**
	 * The list is read once, however many documents the record has.
	 */
	public function testNumberOfQueriesDoesNotDependOnTheNumberOfDocuments(): void
	{
		$partnerId = TestDatabase::createPartner();
		$render = fn (): string => $this->renderPresenter('Admin:Partner', ['action' => 'update', 'id' => $partnerId]);

		TestDatabase::createFile([FileTableMap::COL_DIR => 'partners/' . $partnerId]);
		$render();
		$queriesOfOne = $this->countSelects($render);
		foreach (range(1, 5) as $_) {
			TestDatabase::createFile([FileTableMap::COL_DIR => 'partners/' . $partnerId]);
		}

		self::assertSame($queriesOfOne, $this->countSelects($render));
	}

	private function createOwner(string $presenter): int
	{
		return match ($presenter) {
			'Babysitter' => TestDatabase::createBabysitter(),
			'Family' => TestDatabase::createFamily(),
			'Partner' => TestDatabase::createPartner(),
			'Agency' => TestDatabase::createAgency(),
			'Turnus' => TestDatabase::createTurnus(),
			default => self::fail('Unknown document presenter ' . $presenter),
		};
	}

	private function renderDocuments(string $presenter, string $tab, int $ownerId, string $component): Element
	{
		$document = $this->renderDocument('Admin:' . $presenter, ['action' => 'update', 'id' => $ownerId] + ($tab === '' ? [] : ['tab' => $tab]));
		$box = $document->querySelector('#frm-' . $component . '-uploadForm')?->closest('.divone');
		self::assertNotNull($box);

		return $box;
	}

	/**
	 * @return list<array<string, string|null>>
	 */
	private function readDocuments(Element $box, string $component): array
	{
		return array_map(function (Element $link) use ($component): array {
			$row = $link->parentElement?->parentElement;
			self::assertNotNull($row);
			$form = $row->querySelector('form.js-autosave-form');
			self::assertNotNull($form);
			parse_str((string) parse_url((string) $link->getAttribute('href'), PHP_URL_QUERY), $query);
			self::assertSame($component . '-download', $query['do'] ?? null);
			$status = $form->querySelector('select[name=status]');
			$badge = $row->querySelector('.badge');

			return [
				'link' => $component . '-id=' . (is_string($query[$component . '-id'] ?? null) ? $query[$component . '-id'] : ''),
				'icon' => basename((string) $link->querySelector('img')?->getAttribute('src')),
				'id' => (string) $form->querySelector('input[name=id]')?->getAttribute('value'),
				'class' => (string) $form->getAttribute('class'),
				'label' => $this->text($form->querySelector('label')),
				'notice' => (string) $form->querySelector('input[name=notice]')?->getAttribute('value'),
				'validFrom' => (string) $form->querySelector('input[name=validFrom]')?->getAttribute('value'),
				'validTo' => (string) $form->querySelector('input[name=validTo]')?->getAttribute('value'),
				'status' => $status === null ? null : (string) $status->querySelector('option[selected]')?->getAttribute('value'),
				'user' => $this->text($badge),
				'color' => $this->readColor($badge),
				'delete' => (string) $row->querySelector('.document-delete')?->closest('form')?->getAttribute('id'),
			];
		}, $this->findAll($box, 'a[target=_blank]'));
	}
}
