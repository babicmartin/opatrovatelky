<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\Babysitter\PersonType;
use App\Model\Enum\Family\FamilyStatus;
use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\UserTableMap;
use App\Router\RouterFactory;
use Dom\Element;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request as ApplicationRequest;
use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\Http\Request as HttpRequest;
use Nette\Http\UrlScript;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;
use Tests\Support\PHPUnit\QueryCounter;

/**
 * Renders the counts of the side panels, of the statistics page and of the managers with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class StatsRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;
	use QueryCounter;

	private const int StatusActive = FamilyStatus::ACTIVE;
	private const int StatusPaused = 2;

	private const int Slovakia = 1;
	private const int Germany = 2;

	private int $austriaId;
	private int $partnerId;
	private int $emptyPartnerId;
	private int $firstFamilyId;
	private int $secondFamilyId;
	private int $thirdFamilyId;
	private int $projectId;
	private int $adelaId;
	private int $borisId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->createLookups();
		$this->createRecords();
		$this->loginAs(UserRole::ADMIN);
	}

	protected function tearDown(): void
	{
		$this->logout();

		parent::tearDown();
	}

	public function testFamilyPanelShowsLastFamiliesAndCountsWithoutProjectsAndDeletedOnes(): void
	{
		$panel = $this->getPanel('familyStatsOffcanvas');

		self::assertSame([
			['Tretia Tamara', 'Aktívna', '#198754', $this->detailLink('family', $this->thirdFamilyId)],
			['Druha Dana', 'Pozastavená', '#dc3545', $this->detailLink('family', $this->secondFamilyId)],
			['Prva Petra', 'Aktívna', '#198754', $this->detailLink('family', $this->firstFamilyId)],
		], $this->readLastRecords($panel));

		[$statuses, $countries] = $this->findAll($panel, '.divone');
		self::assertSame([
			['Aktívna', '2', '#198754', $this->listLink('family', ['status' => self::StatusActive])],
			['Pozastavená', '1', '#dc3545', $this->listLink('family', ['status' => self::StatusPaused])],
		], $this->readStatusItems($statuses));
		self::assertSame([
			['Slovensko', '1', null, $this->listLink('family', ['country' => self::Slovakia])],
			['Rakúsko', '2', 'at.svg', $this->listLink('family', ['country' => $this->austriaId])],
		], $this->readCountryItems($countries));
	}

	public function testProjectPanelShowsOnlyProjects(): void
	{
		$panel = $this->getPanel('projectStatsOffcanvas');

		self::assertSame([
			['Projektova Pavla', 'Aktívna', '#198754', $this->detailLink('family', $this->projectId)],
		], $this->readLastRecords($panel));
		self::assertSame(
			$this->listLink('project', ['status' => self::StatusActive]),
			$panel->querySelector('td.tcenter a.filterLink')?->getAttribute('href'),
		);

		[$statuses, $countries] = $this->findAll($panel, '.divone');
		self::assertSame([
			['Aktívna', '1', '#198754', $this->listLink('project', ['status' => self::StatusActive])],
		], $this->readStatusItems($statuses));
		self::assertSame([
			['Rakúsko', '1', 'at.svg', $this->listLink('project', ['country' => $this->austriaId])],
		], $this->readCountryItems($countries));
	}

	public function testPartnerPanelKeepsPartnerWithoutActiveFamily(): void
	{
		$rows = array_map(
			fn (Element $row): array => [
				$this->text($row->querySelector('a.titleLink')),
				$this->text($row->querySelector('a.filterLink')),
				$row->querySelector('a.titleLink')?->getAttribute('href'),
				$row->querySelector('a.filterLink')?->getAttribute('href'),
			],
			$this->findAll($this->getPanel('partnerStatsOffcanvas'), 'tbody tr'),
		);

		$emptyLink = $this->detailLink('partner', $this->emptyPartnerId);
		$link = $this->detailLink('partner', $this->partnerId);
		// Neither the deleted family nor the paused one nor the project counts.
		self::assertSame([
			['Partner bez rodiny', '0', $emptyLink, $emptyLink],
			['Partner s rodinou', '1', $link, $link],
		], $rows);
	}

	public function testNamesInTheSidePanelsOpenTheRecord(): void
	{
		$home = $this->renderDocument('Admin:Home');

		foreach ([
			'familyStatsOffcanvas' => $this->thirdFamilyId,
			'projectStatsOffcanvas' => $this->projectId,
			'partnerStatsOffcanvas' => $this->partnerId,
		] as $panelId => $recordId) {
			$links = array_map(
				static fn (Element $link): string => (string) $link->getAttribute('href'),
				$this->findAll($home, '#' . $panelId . ' a.titleLink'),
			);
			$link = array_find($links, static fn (string $href): bool => str_ends_with($href, '/' . $recordId));
			self::assertNotNull($link, $panelId);

			$params = RouterFactory::createRouter()->match(new HttpRequest(new UrlScript('http://opatrovatelky.test' . $link, '/')));
			self::assertNotNull($params, $link);
			$presenter = $params['presenter'];
			unset($params['presenter']);

			self::assertStringContainsString('</html>', $this->renderPresenter($presenter, $params), $link);
		}
	}

	public function testStatsPageCountsTheSameRowsAsTheListsItLinksTo(): void
	{
		$boxes = $this->findAll($this->renderDocument('Admin:Stats'), '.col-3 > .divone');
		self::assertCount(8, $boxes);
		$headings = [];
		$items = [];
		foreach (array_chunk($boxes, 2) as [$statuses, $countries]) {
			$headings[] = [$this->text($statuses->querySelector('h3')), $this->text($countries->querySelector('h3'))];
			$items[] = [$this->readStatusItems($statuses), $this->readCountryItems($countries)];
		}

		self::assertSame([
			['Opatrovateľky - status', 'Opatrovateľky - krajiny'],
			['Rodiny - status', 'Rodiny - krajiny'],
			['Partneri - status', 'Partneri - krajiny'],
			['Agentúry - status', 'Agentúry - krajiny'],
		], $headings);
		self::assertSame([
			[
				[['Aktívna', '1', '#198754', $this->listLink('babysitter', ['status' => 1])]],
				[['Slovensko', '1', null, $this->listLink('babysitter', ['country' => self::Slovakia])]],
			],
			[
				[
					['Aktívna', '2', '#198754', $this->listLink('family', ['status' => self::StatusActive])],
					['Pozastavená', '1', '#dc3545', $this->listLink('family', ['status' => self::StatusPaused])],
				],
				[
					['Slovensko', '1', null, $this->listLink('family', ['country' => self::Slovakia])],
					['Rakúsko', '2', 'at.svg', $this->listLink('family', ['country' => $this->austriaId])],
				],
			],
			[
				[['Aktívny', '2', '#198754', $this->listLink('partner', ['status' => 1])]],
				[['Slovensko', '2', null, $this->listLink('partner', ['country' => self::Slovakia])]],
			],
			[
				[['Aktívny', '1', '#198754', $this->listLink('agency', ['status' => 1])]],
				[['Nemecko', '1', null, $this->listLink('agency', ['country' => self::Germany])]],
			],
		], $items);
	}

	public function testFamilyListShowsEveryManagerWithTheNumberOfActiveFamilies(): void
	{
		// The deleted family does not count, a manager without a family stays in the list.
		self::assertSame([
			['Adela Spravkyna - 1 rodina', $this->listLink('family', ['user' => $this->adelaId, 'status' => self::StatusActive])],
			['Boris Spravca - 0 rodín', $this->listLink('family', ['user' => $this->borisId, 'status' => self::StatusActive])],
		], $this->readManagers('Admin:Family'));
	}

	public function testProjectListShowsEveryManagerWithTheNumberOfActiveProjects(): void
	{
		self::assertSame([
			['Adela Spravkyna - 0 projektov', $this->listLink('project', ['user' => $this->adelaId, 'status' => self::StatusActive])],
			['Boris Spravca - 1 projekt', $this->listLink('project', ['user' => $this->borisId, 'status' => self::StatusActive])],
		], $this->readManagers('Admin:Project'));
	}

	public function testSidePanelsNeedAtMostSevenQueriesTogether(): void
	{
		self::assertLessThanOrEqual(7, $this->countSelectsOfControls('Admin:Home', ['familyOffcanvas', 'projectOffcanvas', 'partnerOffcanvas']));
	}

	public function testStatsPageNeedsAtMostEightQueries(): void
	{
		self::assertLessThanOrEqual(8, $this->countSelectsOfControls('Admin:Stats', ['statsOverview']));
	}

	private function createLookups(): void
	{
		$this->austriaId = TestDatabase::createCountry([
			CountryTableMap::COL_NAME => 'Rakúsko',
			CountryTableMap::COL_COUNTRY => 'DE',
			CountryTableMap::COL_IMAGE => 'at.svg',
		]);
		TestDatabase::insert(StatusFamilyTableMap::TABLE_NAME, [
			StatusFamilyTableMap::COL_ID => self::StatusPaused,
			StatusFamilyTableMap::COL_STATUS => 'Pozastavená',
			StatusFamilyTableMap::COL_COLOR => '#dc3545',
		]);
		TestDatabase::insert(StatusFamilyTableMap::TABLE_NAME, [
			StatusFamilyTableMap::COL_ID => 3,
			StatusFamilyTableMap::COL_STATUS => 'Bez rodiny',
			StatusFamilyTableMap::COL_COLOR => '#000000',
		]);
	}

	private function createRecords(): void
	{
		$this->borisId = $this->createManager('Boris', 'Spravca');
		$this->adelaId = $this->createManager('Adela', 'Spravkyna');
		$this->partnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner s rodinou']);
		$this->emptyPartnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner bez rodiny']);
		TestDatabase::createAgency([AgencyTableMap::COL_STATE => self::Germany]);
		TestDatabase::createBabysitter();
		TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'W-001',
			OpatrovatelkaTableMap::COL_TYPE => PersonType::WORKER->value,
			OpatrovatelkaTableMap::COL_COUNTRY => $this->austriaId,
		]);

		$this->firstFamilyId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Petra',
			FamilyTableMap::COL_SURNAME => 'Prva',
			FamilyTableMap::COL_PARTNER_ID => $this->partnerId,
			FamilyTableMap::COL_USER_ID => $this->adelaId,
		]);
		$this->secondFamilyId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Dana',
			FamilyTableMap::COL_SURNAME => 'Druha',
			FamilyTableMap::COL_STATUS => self::StatusPaused,
			FamilyTableMap::COL_STATE => $this->austriaId,
			FamilyTableMap::COL_PARTNER_ID => $this->partnerId,
			FamilyTableMap::COL_USER_ID => $this->adelaId,
		]);
		$this->thirdFamilyId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Tamara',
			FamilyTableMap::COL_SURNAME => 'Tretia',
			FamilyTableMap::COL_STATE => $this->austriaId,
		]);
		TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Zita',
			FamilyTableMap::COL_SURNAME => 'Zmazana',
			FamilyTableMap::COL_DELETED => 1,
			FamilyTableMap::COL_PARTNER_ID => $this->partnerId,
			FamilyTableMap::COL_USER_ID => $this->adelaId,
		]);
		$this->projectId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Pavla',
			FamilyTableMap::COL_SURNAME => 'Projektova',
			FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value,
			FamilyTableMap::COL_STATE => $this->austriaId,
			FamilyTableMap::COL_PARTNER_ID => $this->partnerId,
			FamilyTableMap::COL_USER_ID => $this->borisId,
		]);
	}

	private function createManager(string $name, string $secondName): int
	{
		return TestDatabase::createUser([
			UserTableMap::COL_NAME => $name,
			UserTableMap::COL_SECOND_NAME => $secondName,
			UserTableMap::COL_EMAIL => strtolower($name) . '@example.test',
			UserTableMap::COL_PERMISSION => UserRole::DEALER->getPermissionId(),
		]);
	}

	private function getPanel(string $id): Element
	{
		$panel = $this->renderDocument('Admin:Home')->querySelector('#' . $id);
		self::assertNotNull($panel, $id);

		return $panel;
	}

	/**
	 * @return list<array{string, string, string|null, string|null}> name, status, status colour, link
	 */
	private function readLastRecords(Element $panel): array
	{
		return array_map(
			fn (Element $row): array => [
				$this->text($row->querySelector('a.titleLink')),
				$this->text($row->querySelector('.badge')),
				$this->readColor($row->querySelector('.badge')),
				$row->querySelector('a.titleLink')?->getAttribute('href'),
			],
			$this->findAll($panel, 'tbody tr'),
		);
	}

	/**
	 * @return list<array{string, string, string|null, string|null}> title, count, colour, link
	 */
	private function readStatusItems(Element $box): array
	{
		return array_map(
			function (Element $link): array {
				[$color, $title, $count] = $this->findAll($link, 'div');

				return [$this->text($title), $this->text($count), $this->readColor($color), $link->getAttribute('href')];
			},
			$this->findAll($box, 'a.filterLink'),
		);
	}

	/**
	 * @return list<array{string, string, string|null, string|null}> title, count, image, link
	 */
	private function readCountryItems(Element $box): array
	{
		return array_map(
			function (Element $link): array {
				[$flag, $title, $count] = $this->findAll($link, 'div');
				$source = $flag->querySelector('img')?->getAttribute('src');

				return [
					$this->text($title),
					$this->text($count),
					$source === null ? null : basename($source),
					$link->getAttribute('href'),
				];
			},
			$this->findAll($box, 'a.filterLink'),
		);
	}

	/**
	 * @return list<array{string, string|null}> text, link
	 */
	private function readManagers(string $presenter): array
	{
		return array_map(
			fn (Element $link): array => [$this->text($link), $link->getAttribute('href')],
			$this->findAll($this->renderDocument($presenter), 'a.btn.btn-success[href*="user="]'),
		);
	}

	private function detailLink(string $module, int $id): string
	{
		return '/' . $module . '/update/' . $id;
	}

	/**
	 * @param array<string, int> $filter
	 */
	private function listLink(string $module, array $filter): string
	{
		return '/' . $module . '?' . http_build_query($filter);
	}

	/**
	 * @param list<string> $names
	 */
	private function countSelectsOfControls(string $presenterName, array $names): int
	{
		$presenter = $this->getContainer()->getByType(IPresenterFactory::class)->createPresenter($presenterName);
		self::assertInstanceOf(Presenter::class, $presenter);
		$presenter->autoCanonicalize = false;
		$presenter->run(new ApplicationRequest($presenterName, 'GET', ['action' => 'default']));

		return $this->countSelects(static function () use ($presenter, $names): void {
			foreach ($names as $name) {
				$control = $presenter->getComponent($name);
				self::assertInstanceOf(Control::class, $control);
				self::assertTrue(method_exists($control, 'render'));
				ob_start();
				try {
					$control->render();
					self::assertNotSame('', trim((string) ob_get_contents()), $name);
				} finally {
					ob_end_clean();
				}
			}
		});
	}
}
