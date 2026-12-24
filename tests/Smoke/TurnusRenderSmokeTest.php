<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Turnus\TurnusStatus;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Security\Authorization\AuthorizatorFactory;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Dom\Element;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\RedirectResponse;
use Nette\Security\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;
use Tests\Support\PHPUnit\QueryCounter;

/**
 * Renders the list, the detail and the month of turnuses and the widgets of the home page with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class TurnusRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;
	use QueryCounter;

	/** IDs of the live codelist. */
	private const int Slovakia = 1;
	private const int Germany = 2;
	private const int Austria = 3;

	private const int PaidInvoice = 3;
	private const int CancelledInvoice = 5;

	/** Codelist => column with the label. They get items up to 9, so every field can hold a value of its own. */
	private const array Codelists = [
		'sn_select_payment_period' => 'status',
		'sn_select_work_position' => 'position',
		'sn_select_working_status' => 'slovak',
		'sn_status_complaint' => 'status',
		'sn_status_documents_a1' => 'status',
		'sn_status_fa' => 'status',
		'sn_status_turnus' => 'status',
	];

	private const string Red = '#dc3545';
	private const string Green = '#198754';
	private const string Highlight = '#d6f2fa';

	private int $userId;

	protected function setUp(): void
	{
		parent::setUp();

		$database = $this->getDatabase();
		$database->table(CountryTableMap::TABLE_NAME)->get(self::Germany)?->update([CountryTableMap::COL_IMAGE => 'de.svg']);
		TestDatabase::createCountry(['id' => self::Austria, CountryTableMap::COL_NAME => 'Rakúsko', CountryTableMap::COL_IMAGE => 'at.svg']);
		foreach (self::Codelists as $table => $labelColumn) {
			$hasColor = in_array($table, ['sn_status_fa', 'sn_status_turnus'], true);
			$rows = [];
			for ($id = $database->table($table)->max('id') + 1; $id <= 9; $id++) {
				$rows[] = ['id' => $id, $labelColumn => 'Položka ' . $id] + ($hasColor ? ['color' => self::Red] : []);
			}
			$database->table($table)->insert($rows);
		}
		$database->table('sn_status_documents_a1')->get(1)?->update(['icon' => 'checkmark-circle']);
		$database->table('sn_status_turnus')->insert([
			['id' => TurnusStatus::FINISHED, 'status' => 'Dokončený', 'color' => self::Red],
			['id' => TurnusStatus::STORNO, 'status' => 'Storno', 'color' => self::Red],
		]);

		$this->userId = $this->loginAs(UserRole::CEO);
	}

	protected function tearDown(): void
	{
		$this->logout();

		parent::tearDown();
	}

	public function testListShowsTheNewestRowFirst(): void
	{
		$familyId = $this->createFamily('Rodinná & syn', self::Austria);
		$babysitterId = $this->createBabysitter('Opatrovná');
		$agencyId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Agentúra & spol.']);
		$handlerId = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'riesi@example.test', UserTableMap::COL_ACRONYM => 'RI', UserTableMap::COL_COLOR => '#456789']);
		$bareId = $this->createTurnus([TurnusTableMap::COL_DATE_FROM => null, TurnusTableMap::COL_DATE_TO => null, TurnusTableMap::COL_STATUS => 0]);
		$deletedFamilyId = $this->createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $this->createFamily('Zmazaná', self::Germany, [FamilyTableMap::COL_DELETED => 1]),
			TurnusTableMap::COL_INVOICE_STATUS => self::PaidInvoice,
		]);
		$fullId = $this->createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_AGENCY_ID => $agencyId,
			TurnusTableMap::COL_USER_ID => $handlerId,
			TurnusTableMap::COL_STATUS => 2,
			TurnusTableMap::COL_STATUS_A1 => 1,
			TurnusTableMap::COL_DATE_FROM => '2026-01-05',
			TurnusTableMap::COL_DATE_TO => '2026-02-06',
		]);
		$this->createTurnus([TurnusTableMap::COL_DELETED => 1]);
		$this->createTurnus([TurnusTableMap::COL_STATUS => TurnusStatus::FINISHED]);
		$this->createTurnus([TurnusTableMap::COL_STATUS => TurnusStatus::STORNO]);

		$document = $this->renderList();

		self::assertSame('Zoznam turnusov (3)', $this->readTitle($document));
		self::assertSame([
			[
				self::Highlight, 'Neuhradená faktúra', 'Ukončený', '#6c757d', '/turnus?status=2', '5.1.2026', '6.2.2026',
				'at.svg', 'Mária Rodinná & syn', '/family/update/' . $familyId, 'Anna Opatrovná', '/babysitter/update/' . $babysitterId,
				'Agentúra & spol.', 'RI', '#456789', 'checkmark-circle', 'Vybavené', '/turnus/update/' . $fullId,
			],
			[
				null, null, 'Aktívny', self::Green, '/turnus?status=1', '1.6.2026', '30.6.2026',
				'de.svg', 'Mária Zmazaná', null, '', null,
				'', '', null, null, null, '/turnus/update/' . $deletedFamilyId,
			],
			[
				null, null, '', null, '/turnus?status=0', '', '',
				null, '', null, '', null,
				'', '', null, null, null, '/turnus/update/' . $bareId,
			],
		], $this->readList($document));
	}

	public function testOnlyAnUnpaidInvoiceIsHighlighted(): void
	{
		$create = fn (int $invoiceStatus, int $countryId = self::Germany): int => $this->createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $this->createFamily('Krajina ' . $countryId, $countryId),
			TurnusTableMap::COL_INVOICE_STATUS => $invoiceStatus,
		]);
		$create(0, self::Slovakia);
		$create(self::CancelledInvoice);
		$create(self::PaidInvoice);
		$create(0, self::Austria);
		$create(1);

		self::assertSame([self::Highlight, self::Highlight, null, null, null], array_column($this->readList($this->renderList()), 0));
	}

	public function testWrongColourOfTheUserIsNotPrinted(): void
	{
		$userId = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'farba@example.test', UserTableMap::COL_ACRONYM => 'FA', UserTableMap::COL_COLOR => 'red;zoom:9']);
		$this->createTurnus([TurnusTableMap::COL_USER_ID => $userId]);

		$html = $this->renderPresenter('Admin:Turnus');

		self::assertStringContainsString('>FA</span>', $html);
		self::assertStringNotContainsString('zoom:9', $html);
	}

	public function testEachFilterKeepsOnlyTheMatchingRow(): void
	{
		$agencyId = TestDatabase::createAgency();
		$matchingId = $this->createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $this->createFamily('Hľadaná', self::Austria),
			TurnusTableMap::COL_AGENCY_ID => $agencyId,
			TurnusTableMap::COL_STATUS => 9,
		]);
		$otherId = $this->createTurnus([TurnusTableMap::COL_FAMILY_ID => $this->createFamily('Ostatná', self::Germany)]);
		$filters = ['country' => self::Austria, 'agency' => $agencyId, 'status' => 9];

		foreach ($filters as $name => $value) {
			self::assertSame([$matchingId], $this->readIds($this->renderList([$name => $value])), $name);
			// Unlike the lists of people, zero means that the filter is not set.
			self::assertSame([$otherId, $matchingId], $this->readIds($this->renderList([$name => 0])), $name . ' = 0');
			self::assertSame([$otherId, $matchingId], $this->readIds($this->renderList([$name => -1])), $name . ' = -1');
		}
		self::assertSame([$matchingId], $this->readIds($this->renderList($filters)));
		self::assertSame([], $this->readIds($this->renderList(['status' => 1] + $filters)));
	}

	public function testFinishedAndCancelledTurnusesHaveListsOfTheirOwn(): void
	{
		$today = $this->day();
		$finished = [TurnusTableMap::COL_STATUS => TurnusStatus::FINISHED];
		$laterId = $this->createTurnus([TurnusTableMap::COL_DATE_TO => $today] + $finished);
		$earlierId = $this->createTurnus([TurnusTableMap::COL_DATE_TO => $this->day('-5 days')] + $finished);
		$futureId = $this->createTurnus([TurnusTableMap::COL_DATE_TO => $this->day('+5 days')] + $finished);
		$cancelledId = $this->createTurnus([TurnusTableMap::COL_STATUS => TurnusStatus::STORNO]);
		$currentId = $this->createTurnus();

		// Without a chosen order the finished ones go from the latest end, everything else from the newest record.
		self::assertSame([$laterId, $earlierId], $this->readIds($this->renderList(['finish' => 1])));
		self::assertSame([$futureId, $earlierId, $laterId], $this->readIds($this->renderList(['status' => TurnusStatus::FINISHED])));
		self::assertSame([$futureId, $earlierId, $laterId], $this->readIds($this->renderList(['finish' => 1, 'status' => TurnusStatus::FINISHED])));
		self::assertSame([$cancelledId], $this->readIds($this->renderList(['finish' => 1, 'status' => TurnusStatus::STORNO])));
		self::assertSame([$earlierId, $laterId], $this->readIds($this->renderList(['finish' => 1, 'status' => TurnusStatus::STORNO, 'order' => 2])));
		self::assertSame([$cancelledId], $this->readIds($this->renderList(['status' => TurnusStatus::STORNO])));
		self::assertSame([$currentId], $this->readIds($this->renderList(['finish' => 0])));
		self::assertSame([$currentId], $this->readIds($this->renderList(['finish' => 2])));

		foreach (['current' => [], 'finished' => ['finish' => 1], 'cancelled' => ['finish' => 1, 'status' => TurnusStatus::STORNO]] as $mode => $params) {
			self::assertSame($mode, $this->renderList($params)->querySelector('#filter-turnus-mode option[selected]')?->getAttribute('value'));
		}
	}

	public function testOrderByADateLeavesOutTheEndedOnes(): void
	{
		$create = fn (?string $from, ?string $to): int => $this->createTurnus([TurnusTableMap::COL_DATE_FROM => $from, TurnusTableMap::COL_DATE_TO => $to]);
		$endedId = $create('2026-01-01', $this->day('-1 day'));
		$shortId = $create('2026-03-01', $this->day());
		$longId = $create('2026-02-01', $this->day('+9 days'));
		$openId = $create('2026-04-01', null);
		$sameId = $create('2026-02-01', $this->day('+9 days'));
		$all = [$sameId, $openId, $longId, $shortId, $endedId];

		foreach ([
			1 => [$sameId, $longId, $shortId, $openId],
			2 => [$openId, $shortId, $sameId, $longId],
			3 => [$openId, $shortId, $sameId, $longId],
			4 => [$sameId, $longId, $shortId, $openId],
			0 => $all,
			5 => $all,
			-1 => $all,
		] as $order => $ids) {
			self::assertSame($ids, $this->readIds($this->renderList(['order' => $order])), 'order ' . $order);
		}
	}

	/**
	 * @return iterable<string, array{array<string, int>, list<string>, list<string>}> parameters, icons and links of both dates
	 */
	public static function orders(): iterable
	{
		yield 'none' => [[], ['right', 'right'], ['?order=1', '?order=2']];
		yield 'from, ascending' => [['order' => 1], ['down', 'right'], ['?order=3', '?order=2']];
		yield 'to, ascending' => [['order' => 2], ['right', 'down'], ['?order=1', '?order=4']];
		yield 'from, descending' => [['order' => 3], ['up', 'right'], ['?order=1', '?order=2']];
		yield 'to, descending' => [['order' => 4], ['right', 'up'], ['?order=1', '?order=2']];
		yield 'unknown' => [['order' => 9], ['right', 'right'], ['?order=1', '?order=2']];
		yield 'with filters' => [
			['order' => 1, 'finish' => 1, 'status' => 4, 'country' => 2, 'agency' => 6],
			['down', 'right'],
			['?order=3&finish=1&status=4&country=2&agency=6', '?order=2&finish=1&status=4&country=2&agency=6'],
		];
	}

	/**
	 * @param array<string, int> $params
	 * @param list<string> $icons
	 * @param list<string> $links
	 */
	#[DataProvider('orders')]
	public function testHeadersOfTheDatesOfferTheOtherOrder(array $params, array $icons, array $links): void
	{
		$headers = array_slice($this->findAll($this->findTable($this->renderList($params), 'Zoznam turnusov'), 'th'), 1, 2);

		self::assertSame(['Od', 'Do'], array_map($this->text(...), $headers));
		self::assertSame($icons, array_map(
			static fn (Element $header): string => str_replace('fa fa-caret-', '', (string) $header->querySelector('i')?->getAttribute('class')),
			$headers,
		));
		self::assertSame($links, array_map(fn (Element $header): string => str_replace('/turnus', '', (string) $this->readLink($header)), $headers));
	}

	public function testPagesKeepTheFilterAndThePageAfterTheLastOneShowsTheLast(): void
	{
		$agencyId = TestDatabase::createAgency();
		$familyId = $this->createFamily('Rodinná', self::Germany);
		$rows = [];
		foreach (range(1, 52) as $day) {
			$rows[] = [
				'id' => $day,
				TurnusTableMap::COL_FAMILY_ID => $familyId,
				TurnusTableMap::COL_AGENCY_ID => $agencyId,
				TurnusTableMap::COL_STATUS => TurnusStatus::FINISHED,
				TurnusTableMap::COL_DATE_TO => $this->day('-' . $day . ' days'),
			];
		}
		$this->getDatabase()->table(TurnusTableMap::TABLE_NAME)->insert($rows);
		$this->createTurnus();
		$filter = ['finish' => 1, 'status' => TurnusStatus::FINISHED, 'country' => self::Germany, 'agency' => $agencyId, 'order' => 4];
		$address = '?finish=1&status=10&country=2&agency=' . $agencyId . '&order=4&page=';

		$first = $this->renderList($filter);
		self::assertSame('Zoznam turnusov (52)', $this->readTitle($first));
		self::assertSame(range(1, 50), $this->readIds($first));
		self::assertSame([['«', null], ['1', null], ['2', $address . 2], ['»', $address . 2]], $this->readPages($first));

		foreach ([2, 99] as $page) {
			$last = $this->renderList($filter + ['page' => $page]);
			self::assertSame('Zoznam turnusov (52)', $this->readTitle($last));
			self::assertSame([51, 52], $this->readIds($last));
			self::assertSame([['«', $address . 1], ['1', $address . 1], ['2', null], ['»', null]], $this->readPages($last));
		}
		self::assertCount(50, $this->readIds($this->renderList($filter + ['page' => 0])));
		self::assertSame('?finish=1&page=2', $this->readPages($this->renderList(['finish' => 1]))[2][1]);
	}

	public function testEmptyListSaysSo(): void
	{
		$document = $this->renderList();

		self::assertSame('Zoznam turnusov (0)', $this->readTitle($document));
		self::assertSame('Žiadne turnusy.', $this->text($this->findTable($document, 'Zoznam turnusov')->querySelector('tbody')));
	}

	/**
	 * @return iterable<string, array{int}> type of the person
	 */
	public static function types(): iterable
	{
		yield 'babysitter' => [1];
		yield 'worker' => [2];
		yield 'card without a type' => [0];
	}

	#[DataProvider('types')]
	public function testDetailFillsItsForms(int $type): void
	{
		$babysitterId = TestDatabase::createBabysitter(['id' => 32, OpatrovatelkaTableMap::COL_TYPE => $type]);
		$id = $this->createFullTurnus($babysitterId);

		$document = $this->renderDetail($id);

		$expected = [
			'id' => (string) $id,
			'status' => '2',
			'familyId' => '31',
			'babysitterId' => '32',
			'dateFrom' => '05.01.2026',
			'dateTo' => '06.02.2026',
			'' => '09.12.2025',
			'userId' => '33',
			'agencyId' => '34',
			'partnerId' => '35',
			'workingStatus' => '3',
			'workPositionId' => '4',
			'preinvoiceNumber' => 'PF & 1',
			'invoiceNumber' => 'FA-2',
			'invoiceStatus' => '5',
			'fee' => '1001.5',
			'feeAg' => '102',
			'feeBk' => '103',
			'travelCostsArrival' => '104',
			'travelCostsDeparture' => '105',
			'travelExpenses' => '106 €',
			'bonus' => '107',
			'holiday' => '108',
			'sva' => 'SVA 109',
			'commissionComplet' => '110',
			'commissionPartners' => '111',
			'paymentPeriodPartner' => '6',
			'commission4ms' => '112',
			'paymentPeriod' => '7',
			'remainingPayment' => '113.25',
			'notice' => 'Poznámka & plán',
			'complaint' => 'Reklamácia <b>',
			'complaintStatus' => '8',
		];
		if ($type !== 2) {
			unset($expected['workPositionId']);
		}
		self::assertSame($expected, $this->readForm($document, 'turnusUpdateForm'));
		self::assertSame(
			$type === 2 ? null : '4',
			$document->querySelector('form#frm-turnusUpdateForm input[type=hidden][name=workPositionId]')?->getAttribute('value'),
		);
		self::assertSame(['id' => (string) $id, 'statusA1' => '9'], $this->readForm($document, 'turnusStatusA1Form'));
		self::assertSame(['Jana Autorka', '09.12.2025'], $this->readCreated($document));
		self::assertSame([
			'Zobraziť detail rodiny' => '/family/update/31',
			'Zobraziť detail opatrovateľky' => '/babysitter/update/32',
		], $this->readDetailLinks($document));
	}

	public function testDetailWithoutValuesHasEmptyFields(): void
	{
		$id = $this->createTurnus([
			TurnusTableMap::COL_STATUS => 0,
			TurnusTableMap::COL_DATE_FROM => null,
			TurnusTableMap::COL_DATE_TO => null,
			TurnusTableMap::COL_PREINVOICE_NUMBER => null,
			TurnusTableMap::COL_REMAINING_PAYMENT => null,
		]);

		$document = $this->renderDetail($id);
		$form = $this->readForm($document, 'turnusUpdateForm');

		self::assertSame(['', ''], $this->readCreated($document));
		self::assertSame([], $this->readDetailLinks($document));
		foreach (['dateFrom', 'dateTo', 'preinvoiceNumber', 'remainingPayment', 'notice', 'complaint', 'travelExpenses', 'sva'] as $field) {
			self::assertSame('', $form[$field], $field);
		}
		foreach (['status', 'familyId', 'babysitterId', 'userId', 'agencyId', 'partnerId', 'invoiceStatus', 'complaintStatus', 'fee', 'bonus'] as $field) {
			self::assertSame('0', $form[$field], $field);
		}
		self::assertArrayNotHasKey('workPositionId', $form);
		self::assertSame('0', $document->querySelector('form#frm-turnusUpdateForm input[type=hidden][name=workPositionId]')?->getAttribute('value'));
	}

	public function testMonthShowsTheTurnusesOfFamiliesFromEveryCountry(): void
	{
		$familyId = $this->createFamily('Rodinná & syn', self::Germany);
		$babysitterId = $this->createBabysitter('Opatrovná');
		$create = fn (?string $from, ?string $to, array $values = []): int => $this->createTurnus($values + [
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_DATE_FROM => $from,
			TurnusTableMap::COL_DATE_TO => $to,
		]);
		$fullId = $create('2026-06-05', '2026-06-20', [
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_STATUS => 2,
			TurnusTableMap::COL_FEE => 1200.5,
			TurnusTableMap::COL_TRAVEL_COSTS_ARRIVAL => 15,
			TurnusTableMap::COL_TRAVEL_COSTS_DEPARTURE => 20,
			TurnusTableMap::COL_HOLIDAY => 3,
		]);
		$deletedFamilyId = $create('2026-05-01', null, [
			TurnusTableMap::COL_FAMILY_ID => $this->createFamily('Zmazaná', self::Germany, [FamilyTableMap::COL_DELETED => 1]),
			TurnusTableMap::COL_STATUS => 0,
		]);
		$aroundId = $create('2026-05-31', '2026-07-01');
		$startsId = $create('2026-06-30', '2026-08-01');
		$endsId = $create('2026-04-01', '2026-06-01');
		$create('2026-04-01', '2026-05-31');
		$create('2026-07-01', '2026-07-31');
		$create('2026-07-01', null);
		$create(null, null);
		$create('2026-06-05', '2026-06-20', [TurnusTableMap::COL_DELETED => 1]);
		$create('2026-06-05', '2026-06-20', [TurnusTableMap::COL_FAMILY_ID => 0]);
		$austrianFamilyId = $this->createFamily('Rakúska', self::Austria);
		$austrianId = $create('2026-06-05', '2026-06-20', [TurnusTableMap::COL_FAMILY_ID => $austrianFamilyId]);
		$slovakId = $create('2026-06-05', '2026-06-20', [TurnusTableMap::COL_FAMILY_ID => $this->createFamily('Slovenská', self::Slovakia)]);

		$document = $this->renderDocument('Admin:Turnus', ['action' => 'month', 'year' => 2026, 'month' => 6]);
		$rows = $this->readMonth($document);

		self::assertStringContainsString('Dátum: Jún 2026', $this->text($document));
		self::assertSame([$slovakId, $austrianId, $endsId, $startsId, $aroundId, $deletedFamilyId, $fullId], array_map(static fn (array $row): int => (int) basename((string) end($row)), $rows));
		self::assertSame([
			'', null, '/turnus?status=0', '1.5.2026', '', 'de.svg', 'Mária Zmazaná', null, '', '/babysitter/update/0',
			'0 €', '0 €', '0 €', '0 €', '/turnus/update/' . $deletedFamilyId,
		], $rows[5]);
		self::assertSame([
			'Ukončený', '#6c757d', '/turnus?status=2', '5.6.2026', '20.6.2026', 'de.svg', 'Mária Rodinná & syn', '/family/update/' . $familyId,
			'Anna Opatrovná', '/babysitter/update/' . $babysitterId, '1200.5 €', '15 €', '20 €', '3 €', '/turnus/update/' . $fullId,
		], $rows[6]);
		self::assertSame(['at.svg', 'Mária Rakúska', '/family/update/' . $austrianFamilyId], array_slice($rows[1], 5, 3));
		self::assertSame([null, 'Mária Slovenská'], array_slice($rows[0], 5, 2));
	}

	public function testMonthWithoutTurnusesSaysSo(): void
	{
		$document = $this->renderDocument('Admin:Turnus', ['action' => 'month', 'year' => 2025, 'month' => 13]);

		self::assertStringContainsString('Dátum: December 2025', $this->text($document));
		self::assertStringContainsString('Pre zvolený mesiac nie sú evidované žiadne turnusy.', $this->text($document));
	}

	public function testMonthOfAnImpossibleYearIsNotFound(): void
	{
		foreach ([-1, 0, 10000] as $year) {
			$this->assertRefused(['action' => 'month', 'year' => $year, 'month' => 5], 404);
		}
		foreach ([1, 9999] as $year) {
			self::assertStringContainsString('Dátum: Máj ' . $year, $this->text($this->renderDocument('Admin:Turnus', ['action' => 'month', 'year' => $year, 'month' => 5])));
		}
	}

	public function testHomepageShowsStartsAndEndsOfTheNextTwentyDays(): void
	{
		$familyId = $this->createFamily('Rodinná & syn', self::Austria);
		$babysitterId = $this->createBabysitter('Opatrovná');
		$deletedFamilyId = $this->createFamily('Zmazaná', self::Germany, [FamilyTableMap::COL_DELETED => 1]);
		$create = fn (?string $from, ?string $to, array $values = []): int => $this->createTurnus($values + [
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_DATE_FROM => $from,
			TurnusTableMap::COL_DATE_TO => $to,
		]);
		$today = $this->day();
		$lastDay = $this->day('+20 days');
		$lastId = $create($lastDay, null, [
			TurnusTableMap::COL_FAMILY_ID => $deletedFamilyId,
			TurnusTableMap::COL_INVOICE_STATUS => self::PaidInvoice,
			TurnusTableMap::COL_STATUS => 0,
		]);
		$todayId = $create($today, $lastDay);
		$endsId = $create('2026-01-01', $today, [
			TurnusTableMap::COL_FAMILY_ID => $deletedFamilyId,
			TurnusTableMap::COL_INVOICE_STATUS => self::PaidInvoice,
			TurnusTableMap::COL_STATUS => 2,
		]);
		$create($this->day('-2 days'), $this->day('-2 days'));
		$create($this->day('+21 days'), $this->day('+21 days'));
		$create($today, $today, [TurnusTableMap::COL_STATUS => TurnusStatus::STORNO]);
		$create($today, $today, [TurnusTableMap::COL_DELETED => 1]);

		$document = $this->renderDocument('Admin:Home');
		$date = static fn (string $day): string => date('j.n.Y', (int) strtotime($day));
		$family = ['at.svg', 'Mária Rodinná & syn', '/family/update/' . $familyId];
		$deletedFamily = ['de.svg', 'Mária Zmazaná', null];
		$babysitter = ['Anna Opatrovná', '/babysitter/update/' . $babysitterId];
		$highlighted = [self::Highlight, 'Neuhradená faktúra', 'Aktívny', self::Green];

		self::assertSame([
			[...$highlighted, $date($today), $date($lastDay), ...$family, ...$babysitter, '/turnus/update/' . $todayId],
			[null, null, '', null, $date($lastDay), '', ...$deletedFamily, ...$babysitter, '/turnus/update/' . $lastId],
		], $this->readUpcoming($document, 'Zoznam najbližších nástupov na turnus - 20 dní'));
		self::assertSame([
			[null, null, 'Ukončený', '#6c757d', $date($today), ...$deletedFamily, ...$babysitter, '/turnus/update/' . $endsId],
			[...$highlighted, $date($lastDay), ...$family, ...$babysitter, '/turnus/update/' . $todayId],
		], $this->readUpcoming($document, 'Zoznam najbližších ukončení turnusu - 20 dní'));
	}

	public function testHomepageShowsUnpaidInvoicesOfTradesmen(): void
	{
		$create = fn (int $babysitterId, array $values = []): int => $this->createTurnus($values + [
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_INVOICE_STATUS => 1,
			TurnusTableMap::COL_WORKING_STATUS => 2,
			TurnusTableMap::COL_PREINVOICE_NUMBER => 'PF & 7',
		]);
		$longNameId = $this->createBabysitter('Dlhopriezviskovičová-Nová');
		$withoutSurnameId = $this->createBabysitter('');
		$first = $create($longNameId);
		$second = $create($withoutSurnameId, [
			TurnusTableMap::COL_INVOICE_STATUS => 0,
			TurnusTableMap::COL_PREINVOICE_NUMBER => null,
			TurnusTableMap::COL_STATUS => 0,
		]);
		$create($longNameId, [TurnusTableMap::COL_INVOICE_STATUS => self::PaidInvoice]);
		$create($longNameId, [TurnusTableMap::COL_INVOICE_STATUS => self::CancelledInvoice]);
		$create($longNameId, [TurnusTableMap::COL_WORKING_STATUS => 1]);
		$create($longNameId, [TurnusTableMap::COL_STATUS => TurnusStatus::STORNO]);
		$create($longNameId, [TurnusTableMap::COL_DELETED => 1]);
		$create(0);

		$rows = array_map(function (Element $row): array {
			[$name, $number, $status] = $this->findAll($row, 'td');
			self::assertSame($this->readLink($name), $this->readLink($number));
			self::assertSame($this->readLink($name), $this->readLink($status));

			return [$this->text($name), $this->text($number), $this->text($status), $this->readColor($status->querySelector('.badge')), $this->readLink($name)];
		}, $this->findAll($this->findTable($this->renderDocument('Admin:Home'), 'Neuhradené faktúry'), 'tbody tr'));

		self::assertSame([
			['Anna', '', '', null, '/turnus/update/' . $second],
			// Twenty letters, two of them have two bytes.
			['Dlhopriezviskovičová', 'PF & 7', 'Neuhradená', self::Red, '/turnus/update/' . $first],
		], $rows);
	}

	public function testHomepageWithoutTurnusesHasNoTables(): void
	{
		$this->createTurnus();

		$titles = array_map($this->text(...), $this->findAll($this->renderDocument('Admin:Home'), '.tableone-title'));

		self::assertSame([], array_values(array_filter($titles, static fn (string $title): bool => str_contains($title, 'turnus') || str_contains($title, 'faktúr'))));
	}

	/** Every real role may open families and babysitters, so the plain names are shown with an authorizator that takes them away. */
	public function testNamesAreLinksOnlyForARoleThatMayOpenThem(): void
	{
		$id = $this->createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $this->createFamily('Rodinná', self::Germany),
			TurnusTableMap::COL_BABYSITTER_ID => $this->createBabysitter('Opatrovná'),
		]);

		$this->withoutResources([Resource::FAMILY, Resource::BABYSITTER], function () use ($id): void {
			$row = $this->readList($this->renderList())[0];
			self::assertSame(['de.svg', 'Mária Rodinná', null, 'Anna Opatrovná', null], array_slice($row, 7, 5));
			self::assertSame([], $this->readDetailLinks($this->renderDetail($id)));
		});
	}

	public function testRoleWithoutTheModuleOpensNoPageOfTurnuses(): void
	{
		$id = $this->createTurnus();
		$pages = [[], ['action' => 'update', 'id' => $id], ['action' => 'month'], ['action' => 'selectMonth']];

		$this->withoutResources([Resource::TURNUS], function () use ($pages): void {
			foreach ($pages as $params) {
				$this->assertRefused($params, 403);
			}
		});
	}

	public function testDeletedAndUnknownTurnusIsNotFound(): void
	{
		foreach ([$this->createTurnus([TurnusTableMap::COL_DELETED => 1]), 999999, 0] as $id) {
			$this->assertRefused(['action' => 'update', 'id' => $id], 404);
		}
	}

	public function testGuestOpensNoPageOfTurnuses(): void
	{
		$id = $this->createTurnus();
		$this->logout();

		foreach ([[], ['action' => 'update', 'id' => $id], ['action' => 'month']] as $params) {
			$response = $this->runPresenter('Admin:Turnus', $params);

			self::assertInstanceOf(RedirectResponse::class, $response);
			self::assertSame('/login/', parse_url($response->getUrl(), PHP_URL_PATH));
		}
	}

	public function testMoreRowsDoNotNeedMoreQueries(): void
	{
		$createRow = fn (): int => $this->createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $this->createFamily('Rodinná', self::Germany),
			TurnusTableMap::COL_BABYSITTER_ID => $this->createBabysitter('Opatrovná'),
			TurnusTableMap::COL_USER_ID => $this->userId,
			TurnusTableMap::COL_WORKING_STATUS => 2,
			TurnusTableMap::COL_DATE_FROM => $this->day(),
			TurnusTableMap::COL_DATE_TO => $this->day('+1 day'),
		]);
		$pages = ['Admin:Turnus' => ['action' => 'default'], 'Admin:Home' => []];
		$count = function () use ($pages): array {
			$counts = [];
			foreach ($pages as $presenter => $params) {
				$counts[$presenter] = $this->countSelects(fn (): string => $this->renderPresenter($presenter, $params));
			}
			$counts['month'] = $this->countSelects(fn (): string => $this->renderPresenter('Admin:Turnus', ['action' => 'month', 'month' => date('n')]));

			return $counts;
		};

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
	private function createTurnus(array $values = []): int
	{
		return TestDatabase::createTurnus($values);
	}

	/**
	 * Every field shown in the detail has its own value, so two swapped ones do not go unnoticed.
	 */
	private function createFullTurnus(int $babysitterId): int
	{
		return $this->createTurnus([
			TurnusTableMap::COL_FAMILY_ID => TestDatabase::createFamily(['id' => 31]),
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_USER_ID => TestDatabase::createUser(['id' => 33, UserTableMap::COL_EMAIL => 'riesi@example.test']),
			TurnusTableMap::COL_AGENCY_ID => TestDatabase::createAgency(['id' => 34]),
			TurnusTableMap::COL_PARTNER_ID => TestDatabase::createPartner(['id' => 35, PartnerTableMap::COL_NAME => 'Partner']),
			TurnusTableMap::COL_USER_CREATED => TestDatabase::createUser([
				UserTableMap::COL_NAME => 'Jana',
				UserTableMap::COL_SECOND_NAME => 'Autorka',
				UserTableMap::COL_EMAIL => 'autorka@example.test',
			]),
			TurnusTableMap::COL_DATE_CREATED => '2025-12-09',
			TurnusTableMap::COL_DATE_FROM => '2026-01-05',
			TurnusTableMap::COL_DATE_TO => '2026-02-06',
			TurnusTableMap::COL_STATUS => 2,
			TurnusTableMap::COL_WORKING_STATUS => 3,
			TurnusTableMap::COL_WORK_POSITION_ID => 4,
			TurnusTableMap::COL_INVOICE_STATUS => 5,
			TurnusTableMap::COL_PAYMENT_PERIOD_PARTNER => 6,
			TurnusTableMap::COL_PAYMENT_PERIOD => 7,
			TurnusTableMap::COL_COMPLAINT_STATUS => 8,
			TurnusTableMap::COL_STATUS_A1 => 9,
			TurnusTableMap::COL_PREINVOICE_NUMBER => 'PF & 1',
			TurnusTableMap::COL_INVOICE_NUMBER => 'FA-2',
			TurnusTableMap::COL_FEE => 1001.5,
			TurnusTableMap::COL_FEE_AG => 102,
			TurnusTableMap::COL_FEE_BK => 103,
			TurnusTableMap::COL_TRAVEL_COSTS_ARRIVAL => 104,
			TurnusTableMap::COL_TRAVEL_COSTS_DEPARTURE => 105,
			TurnusTableMap::COL_TRAVEL_EXPENSES => '106 €',
			TurnusTableMap::COL_BONUS => 107,
			TurnusTableMap::COL_HOLIDAY => 108,
			TurnusTableMap::COL_SVA => 'SVA 109',
			TurnusTableMap::COL_COMMISSION_COMPLET => 110,
			TurnusTableMap::COL_COMMISSION_PARTNERS => 111,
			TurnusTableMap::COL_COMMISSION_4MS => 112,
			TurnusTableMap::COL_REMAINING_PAYMENT => 113.25,
			TurnusTableMap::COL_NOTICE => 'Poznámka & plán',
			TurnusTableMap::COL_COMPLAINT => 'Reklamácia <b>',
		]);
	}

	/**
	 * @param array<string, mixed> $values
	 */
	private function createFamily(string $surname, int $countryId, array $values = []): int
	{
		return TestDatabase::createFamily($values + [
			FamilyTableMap::COL_NAME => 'Mária',
			FamilyTableMap::COL_SURNAME => $surname,
			FamilyTableMap::COL_STATE => $countryId,
		]);
	}

	private function createBabysitter(string $surname): int
	{
		return TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_SURNAME => $surname]);
	}

	private function day(string $modifier = 'today'): string
	{
		return date('Y-m-d', (int) strtotime($modifier));
	}

	/**
	 * @param list<Resource> $resources
	 */
	private function withoutResources(array $resources, callable $callback): void
	{
		$user = $this->getContainer()->getByType(User::class);
		$originalAuthorizator = $user->getAuthorizator();
		$acl = $this->getContainer()->getByType(AuthorizatorFactory::class)->create();
		foreach ($resources as $resource) {
			$acl->deny(UserRole::CEO->value, $resource->value);
		}
		$user->setAuthorizator($acl);
		try {
			$callback();
		} finally {
			// The container is shared by all tests; a replaced authorizator must not leak out of this one.
			$user->setAuthorizator($originalAuthorizator);
		}
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function assertRefused(array $params, int $code): void
	{
		try {
			$this->runPresenter('Admin:Turnus', $params);
			self::fail('The page must be refused.');
		} catch (BadRequestException $exception) {
			self::assertSame($code, $exception->getCode());
		}
	}

	/**
	 * @param array<string, int> $filter
	 */
	private function renderList(array $filter = []): Element
	{
		return $this->renderDocument('Admin:Turnus', $filter);
	}

	private function renderDetail(int $id): Element
	{
		return $this->renderDocument('Admin:Turnus', ['action' => 'update', 'id' => $id]);
	}

	private function findTable(Element $document, string $title): Element
	{
		foreach ($this->findAll($document, '.tableone') as $table) {
			if (str_starts_with($this->text($table->querySelector('.tableone-title')), $title)) {
				return $table;
			}
		}

		self::fail('Table "' . $title . '" is missing.');
	}

	private function readTitle(Element $document): string
	{
		return $this->text($this->findTable($document, 'Zoznam turnusov')->querySelector('.tableone-title'));
	}

	/**
	 * @return list<int>
	 */
	private function readIds(Element $document): array
	{
		return array_map(
			static fn (Element $button): int => (int) basename((string) $button->getAttribute('href')),
			$this->findAll($this->findTable($document, 'Zoznam turnusov'), 'tbody a.btn'),
		);
	}

	/**
	 * @return array{string|null, string|null} colour of the row and its tooltip
	 */
	private function readHighlight(Element $row): array
	{
		self::assertSame($row->hasAttribute('data-bs-title') ? 'tooltip' : null, $row->getAttribute('data-bs-toggle'));

		return [$this->readColor($row), $row->getAttribute('data-bs-title')];
	}

	/**
	 * @return array{string|null, string, string|null} flag, name of the family and link
	 */
	private function readFamily(Element $cell): array
	{
		$flag = $cell->querySelector('img')?->getAttribute('src');

		return [$flag === null ? null : basename($flag), $this->text($cell), $this->readLink($cell)];
	}

	/**
	 * @return list<list<string|null>> colour, tooltip, status, its colour and link, from, to, flag, family, link, babysitter, link,
	 *     agency, user, colour, A1 icon and its title, link to the turnus
	 */
	private function readList(Element $document): array
	{
		return array_map(function (Element $row): array {
			[$status, $from, $to, $family, $babysitter, $agency, $user, $a1, $button] = $this->findAll($row, 'td');
			$icon = $a1->querySelector('ion-icon');
			self::assertSame($icon?->getAttribute('title'), $icon?->getAttribute('aria-label'));

			return [
				...$this->readHighlight($row),
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
				$this->readLink($status),
				$this->text($from),
				$this->text($to),
				...$this->readFamily($family),
				$this->text($babysitter),
				$this->readLink($babysitter),
				$this->text($agency),
				$this->text($user),
				$this->readColor($user->querySelector('.badge')),
				$icon?->getAttribute('name'),
				$icon?->getAttribute('title'),
				$this->readLink($button),
			];
		}, $this->findAll($this->findTable($document, 'Zoznam turnusov'), 'tbody tr'));
	}

	/**
	 * @return list<list<string|null>> status, its colour and link, from, to, family, link, babysitter, link, fee, arrival, departure,
	 *     holiday, link to the turnus
	 */
	private function readMonth(Element $document): array
	{
		return array_map(function (Element $row): array {
			[$status, $from, $to, $family, $babysitter, $fee, $arrival, $departure, $holiday, $button] = $this->findAll($row, 'td');

			return [
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
				$this->readLink($status),
				$this->text($from),
				$this->text($to),
				...$this->readFamily($family),
				$this->text($babysitter),
				$this->readLink($babysitter),
				$this->text($fee),
				$this->text($arrival),
				$this->text($departure),
				$this->text($holiday),
				$this->readLink($button),
			];
		}, $this->findAll($this->findTable($document, 'Zoznam turnusov'), 'tbody tr'));
	}

	/**
	 * @return list<list<string|null>> colour, tooltip, status, its colour, one or two dates, flag, family, link, babysitter, link,
	 *     link to the turnus
	 */
	private function readUpcoming(Element $document, string $title): array
	{
		return array_map(function (Element $row): array {
			$cells = $this->findAll($row, 'td');
			$status = array_shift($cells);
			self::assertNotNull($status);
			[$family, $babysitter, $button] = array_splice($cells, -3);

			return [
				...$this->readHighlight($row),
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
				...array_map($this->text(...), $cells),
				...$this->readFamily($family),
				$this->text($babysitter),
				$this->readLink($babysitter),
				$this->readLink($button),
			];
		}, $this->findAll($this->findTable($document, $title), 'tbody tr'));
	}

	/**
	 * @return list<string> who created the turnus and when
	 */
	private function readCreated(Element $document): array
	{
		return array_map(
			static fn (Element $input): string => (string) $input->getAttribute('value'),
			$this->findAll($document, 'form#frm-turnusUpdateForm input[disabled]'),
		);
	}

	/**
	 * @return array<string, string|null> label of the button above the form => its address
	 */
	private function readDetailLinks(Element $document): array
	{
		$links = [];
		foreach ($this->findAll($document, 'a.btn') as $button) {
			if (str_starts_with($this->text($button), 'Zobraziť detail')) {
				$links[$this->text($button)] = $button->getAttribute('href');
			}
		}

		return $links;
	}
}
