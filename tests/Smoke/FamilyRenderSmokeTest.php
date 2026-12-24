<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusDocumentTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\StatusFaTableMap;
use App\Model\Table\StatusProposalTableMap;
use App\Model\Table\StatusTurnusTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Dom\Element;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\RedirectResponse;
use Nette\Http\Request as HttpRequest;
use Nette\Http\UrlScript;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * Renders the list and the detail of families and projects with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class FamilyRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;

	private const int Austria = 2;
	private const int Second = 2;
	private const int PaidInvoice = 3;

	private const string Green = '#198754';
	private const string Red = '#dc3545';
	private const string Blue = '#123456';
	private const string Highlight = '#d6f2fa';

	private int $germanyId;
	private int $managerId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->germanyId = TestDatabase::createCountry([
			CountryTableMap::COL_NAME => 'Nemecko',
			CountryTableMap::COL_IMAGE => 'de.svg',
		]);
		TestDatabase::insert(StatusFamilyTableMap::TABLE_NAME, ['id' => self::Second, 'status' => 'Pauza', 'color' => self::Red]);
		TestDatabase::insert(StatusDocumentTableMap::TABLE_NAME, ['id' => self::Second, 'status' => 'Odoslaný', 'color' => self::Red]);
		TestDatabase::insert(StatusFaTableMap::TABLE_NAME, ['id' => self::PaidInvoice, 'status' => 'Uhradená', 'color' => self::Green]);

		$this->loginAs(UserRole::DEALER_JUNIOR);
		$this->managerId = TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Jana',
			UserTableMap::COL_SECOND_NAME => 'Spravna',
			UserTableMap::COL_ACRONYM => 'JS',
			UserTableMap::COL_EMAIL => 'jana.spravna@example.test',
			UserTableMap::COL_COLOR => self::Blue,
		]);
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');

		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{FamilyType}>
	 */
	public static function types(): iterable
	{
		yield 'family' => [FamilyType::FAMILY];
		yield 'project' => [FamilyType::PROJECT];
	}

	#[DataProvider('types')]
	public function testListShowsTheNewestRowFirst(FamilyType $type): void
	{
		$partnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner s naozaj dlhým menom']);
		$bareId = $this->createRow($type, [
			FamilyTableMap::COL_CLIENT_NUMBER => 'KN-1',
			FamilyTableMap::COL_SURNAME => 'Bez údajov',
			FamilyTableMap::COL_STATE => 0,
			FamilyTableMap::COL_STATUS => 0,
		]);
		$fullId = $this->createRow($type, [
			FamilyTableMap::COL_CLIENT_NUMBER => 'KN-2',
			FamilyTableMap::COL_NAME => 'Eva & Ján',
			FamilyTableMap::COL_SURNAME => 'Plná',
			FamilyTableMap::COL_STATE => $this->germanyId,
			FamilyTableMap::COL_STATUS => self::Second,
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_USER_ID => $this->managerId,
			FamilyTableMap::COL_PERSON_EMAIL => 'eva@example.test',
		]);
		$this->createRow($type, [FamilyTableMap::COL_SURNAME => 'Zmazaná', FamilyTableMap::COL_DELETED => 1]);
		$this->createRow($this->otherType($type), [FamilyTableMap::COL_SURNAME => 'Iný typ']);

		$list = $this->listLink($type);
		self::assertSame([
			[
				'KN-2', 'Plná Eva & Ján', '/family/update/' . $fullId,
				'de.svg', $list . '?country=' . $this->germanyId,
				'eva@example.test', 'mailto:eva@example.test',
				'Partner s naozaj', $list . '?partner=' . $partnerId,
				'JS', self::Blue, $list . '?user=' . $this->managerId,
				'Pauza', self::Red, $list . '?status=2',
			],
			[
				'KN-1', 'Bez údajov Maria', '/family/update/' . $bareId,
				'empty.jpg', $list . '?country=0',
				'', 'mailto:',
				'', $list . '?partner=0',
				'', null, $list . '?user=0',
				'', null, $list . '?status=0',
			],
		], $this->readList($this->renderList($type)));
		self::assertSame($this->listTitle($type) . ' (2)', $this->readTitle($this->renderList($type)));
	}

	#[DataProvider('types')]
	public function testEachFilterKeepsOnlyTheMatchingRow(FamilyType $type): void
	{
		$partnerId = TestDatabase::createPartner();
		$this->createRow($type, [
			FamilyTableMap::COL_SURNAME => 'Hľadaná',
			FamilyTableMap::COL_STATE => $this->germanyId,
			FamilyTableMap::COL_STATUS => self::Second,
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_USER_ID => $this->managerId,
			FamilyTableMap::COL_CITY => 'Graz',
		]);
		$this->createRow($type, [FamilyTableMap::COL_SURNAME => 'Ostatná', FamilyTableMap::COL_CITY => 'Wien']);

		foreach ([
			['country' => $this->germanyId],
			['status' => self::Second],
			['partner' => $partnerId],
			['user' => $this->managerId],
			['city' => 'Graz'],
			['country' => $this->germanyId, 'status' => self::Second, 'partner' => $partnerId, 'user' => $this->managerId, 'city' => 'Graz'],
		] as $filter) {
			self::assertSame(['Hľadaná Maria'], $this->readNames($this->renderList($type, $filter)), implode(', ', array_keys($filter)));
		}

		self::assertSame(['Ostatná Maria', 'Hľadaná Maria'], $this->readNames($this->renderList($type, ['city' => ''])));
		// Zero is a filter too: rows without a partner.
		self::assertSame(['Ostatná Maria'], $this->readNames($this->renderList($type, ['partner' => 0])));
		self::assertSame([], $this->readNames($this->renderList($type, ['country' => $this->germanyId, 'city' => 'Wien'])));

		$this->openAddress('first-letter=O');
		self::assertSame(['Ostatná Maria'], $this->readNames($this->renderList($type)));
	}

	/** The type comes from the page, an extra parameter in the address must not change it. */
	#[DataProvider('types')]
	public function testTypeFromTheAddressIsIgnored(FamilyType $type): void
	{
		$this->createRow($type, [FamilyTableMap::COL_SURNAME => 'Vlastná']);
		$this->createRow($this->otherType($type), [FamilyTableMap::COL_SURNAME => 'Cudzia']);
		$this->openAddress('type=' . $this->otherType($type)->value);

		self::assertSame(['Vlastná Maria'], $this->readNames($this->renderList($type, ['type' => $this->otherType($type)->value])));
	}

	#[DataProvider('types')]
	public function testEmptyListSaysSo(FamilyType $type): void
	{
		$document = $this->renderList($type);

		self::assertSame($this->listTitle($type) . ' (0)', $this->readTitle($document));
		self::assertSame(
			$type === FamilyType::FAMILY ? 'Žiadne rodiny.' : 'Žiadne projekty.',
			$this->text($this->findList($document)->querySelector('tbody')),
		);
	}

	#[DataProvider('types')]
	public function testPagesKeepTheFilterAndThePageAfterTheLastOneShowsTheLast(FamilyType $type): void
	{
		$rows = [];
		foreach (range(1, 52) as $number) {
			$rows[] = [
				FamilyTableMap::COL_TYPE => $type->value,
				FamilyTableMap::COL_SURNAME => 'Rodina ' . $number,
				FamilyTableMap::COL_NAME => 'Maria',
				FamilyTableMap::COL_STATE => self::Austria,
				FamilyTableMap::COL_CITY => 'Bad Ischl',
			];
		}
		$this->getDatabase()->table(FamilyTableMap::TABLE_NAME)->insert($rows);
		$this->createRow($type, [FamilyTableMap::COL_CITY => 'Wien']);
		$this->openAddress('first-letter=R');
		$filter = ['country' => self::Austria, 'city' => 'Bad Ischl'];

		$first = $this->renderList($type, $filter);
		self::assertSame($this->listTitle($type) . ' (52)', $this->readTitle($first));
		self::assertSame(
			array_map(static fn (int $number): string => 'Rodina ' . $number . ' Maria', range(52, 3)),
			$this->readNames($first),
		);
		$address = '?country=2&city=Bad+Ischl&first-letter=R&page=';
		self::assertSame([['«', null], ['1', null], ['2', $address . 2], ['»', $address . 2]], $this->readPages($first));

		foreach ([2, 99] as $page) {
			$last = $this->renderList($type, $filter + ['page' => $page]);
			self::assertSame($this->listTitle($type) . ' (52)', $this->readTitle($last));
			self::assertSame(['Rodina 2 Maria', 'Rodina 1 Maria'], $this->readNames($last));
			self::assertSame([['«', $address . 1], ['1', $address . 1], ['2', null], ['»', null]], $this->readPages($last));
		}
		self::assertSame(50, count($this->readNames($this->renderList($type, $filter + ['page' => 0]))));
	}

	#[DataProvider('types')]
	public function testMainTabFillsItsForms(FamilyType $type): void
	{
		$id = $this->createFullRow($type);
		$isProject = $type === FamilyType::PROJECT;

		$document = $this->renderDetail($id);

		self::assertSame($isProject ? 'Projekt' : 'Rodina', $this->text($document->querySelector('h1')));
		self::assertSame(['Eva & Ján Plná', 'KN-7'], $this->readHeader($document));
		self::assertSame(
			['id' => (string) $id] + ($isProject ? ['deProjectNumber' => 'DE-77'] : []) + ['state' => (string) $this->germanyId],
			$this->readForm($document, 'familyShortInfoForm'),
		);
		self::assertSame([
			'id' => (string) $id,
			'type' => (string) $type->value,
			'partnerId' => '1',
			'acquiredByUserId' => (string) $this->managerId,
			'userId' => '1',
			'status' => '2',
			'phone' => '+421 900 111 222',
			'dateStart' => '20.02.2026',
			'dateTo' => '31.12.2026',
			'orderStatus' => '1',
			'contractStatus' => '2',
		] + ($isProject ? ['workStatusStaff' => '1'] : []), $this->readForm($document, 'familyInfoForm'));

		if ($isProject) {
			self::assertSame([
				'id' => (string) $id,
				'projectDescription' => 'Popis & plán',
				'projectPositions' => 'Dva murári',
				'projectAvailablePositions' => '2 miesta',
			], $this->readForm($document, 'familyProjectInfoForm'));
		} else {
			self::assertNull($document->querySelector('form#frm-familyProjectInfoForm'));
		}
	}

	#[DataProvider('types')]
	public function testInfoTabFillsTheAddress(FamilyType $type): void
	{
		$id = $this->createFullRow($type);

		$expected = [
			'id' => (string) $id,
			'companyName' => 'Firma & syn',
			'name' => 'Eva & Ján',
			'surname' => 'Plná',
			'street' => 'Hlavná',
			'streetNumber' => '12/A',
			'psc' => '81101',
			'city' => 'Bratislava',
			'billing' => 'Fakturovať firme',
			'employer' => 'Zamestnávateľ s.r.o.',
			'accommodationAddress' => 'Ubytovňa 5',
			'notice' => 'Poznámka k rodine',
			'personSurname' => 'Kontaktná',
			'personName' => 'Klára',
			'personPhone' => '+421 900 333 444',
			'personEmail' => 'klara@example.test',
			'patientPhone' => '+421 900 555 666',
		];
		if ($type === FamilyType::FAMILY) {
			unset($expected['companyName'], $expected['employer'], $expected['accommodationAddress']);
		}

		self::assertSame($expected, $this->readForm($this->renderDetail($id, 'info'), 'familyAddressForm'));
	}

	#[DataProvider('types')]
	public function testDetailWithoutDatesLeavesTheFieldsEmpty(FamilyType $type): void
	{
		$values = $this->readForm($this->renderDetail($this->createRow($type)), 'familyInfoForm');

		self::assertSame('', $values['dateStart']);
		self::assertSame('', $values['dateTo']);
	}

	#[DataProvider('types')]
	public function testMainTabShowsTurnusesWithoutADateFirstThenTheNewest(FamilyType $type): void
	{
		$isProject = $type === FamilyType::PROJECT;
		$id = $this->createRow($type, [
			FamilyTableMap::COL_NAME => 'Eva',
			FamilyTableMap::COL_SURNAME => 'Plná',
			FamilyTableMap::COL_STATE => $this->germanyId,
			FamilyTableMap::COL_DE_PROJECT_NUMBER => 'DE-77',
		]);
		$babysitterId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_NAME => 'Anna',
			OpatrovatelkaTableMap::COL_SURNAME => 'Starostlivá',
		]);
		$paid = [TurnusTableMap::COL_FAMILY_ID => $id, TurnusTableMap::COL_INVOICE_STATUS => self::PaidInvoice];
		$olderId = TestDatabase::createTurnus($paid + [
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_WORK_POSITION_ID => 1,
			TurnusTableMap::COL_DATE_FROM => '2026-01-05',
			TurnusTableMap::COL_DATE_TO => '2026-02-06',
		]);
		$newerId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $id,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_WORK_POSITION_ID => 2,
			TurnusTableMap::COL_INVOICE_STATUS => 1,
			TurnusTableMap::COL_STATUS => 2,
			TurnusTableMap::COL_DATE_FROM => '2026-03-01',
			TurnusTableMap::COL_DATE_TO => null,
		]);
		$sameDayId = TestDatabase::createTurnus($paid + [TurnusTableMap::COL_DATE_FROM => '2026-03-01', TurnusTableMap::COL_STATUS => 0]);
		$undatedId = TestDatabase::createTurnus($paid + [TurnusTableMap::COL_DATE_FROM => null, TurnusTableMap::COL_DATE_TO => null]);
		TestDatabase::createTurnus($paid + [TurnusTableMap::COL_DELETED => 1]);
		TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $this->createRow($type)]);

		$family = $isProject ? 'DE-77' : 'Eva Plná';
		$familyLink = '/family/update/' . $id;
		$babysitterLink = '/babysitter/update/' . $babysitterId;
		$position = static fn (string $name): array => $isProject ? [$name] : [];
		$tables = $this->findTurnusTables($this->renderDetail($id));

		self::assertCount(2, $tables);
		self::assertSame([
			[null, null, 'Aktívny', self::Green, '', '', $family, $familyLink, '', null, ...$position(''), '/turnus/update/' . $undatedId],
		], $this->readTurnuses($tables[0]));
		self::assertSame([
			[null, null, '', null, '1.3.2026', '30.6.2026', $family, $familyLink, '', null, ...$position(''), '/turnus/update/' . $sameDayId],
			[
				self::Highlight, 'Neuhradená faktúra', 'Ukončený', '#6c757d', '1.3.2026', '', $family, $familyLink,
				'Anna Starostlivá', $babysitterLink, ...$position('Domácnosť'), '/turnus/update/' . $newerId,
			],
			[
				null, null, 'Aktívny', self::Green, '5.1.2026', '6.2.2026', $family, $familyLink,
				'Anna Starostlivá', $babysitterLink, ...$position('Opatrovanie'), '/turnus/update/' . $olderId,
			],
		], $this->readTurnuses($tables[1]));

		$header = $isProject
			? ['Status', 'Od', 'Do', 'Projekt DE', 'Pracovník', 'Pozícia', 'Možnosti']
			: ['Status', 'Od', 'Do', 'Rodina', 'Opatrovateľka', 'Možnosti'];
		foreach ($tables as $table) {
			self::assertSame($header, array_map($this->text(...), $this->findAll($table, 'th')));
		}
	}

	#[DataProvider('types')]
	public function testDetailWithoutTurnusesShowsNoTable(FamilyType $type): void
	{
		self::assertSame([], $this->findTurnusTables($this->renderDetail($this->createRow($type))));
	}

	#[DataProvider('types')]
	public function testProposalsTabShowsTheNewestProposalFirst(FamilyType $type): void
	{
		$id = $this->createRow($type);
		$babysitterId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_NAME => 'Anna',
			OpatrovatelkaTableMap::COL_SURNAME => 'Starostlivá',
		]);
		TestDatabase::insert(StatusProposalTableMap::TABLE_NAME, ['id' => self::Second, 'status' => 'Odmietnutý', 'color' => 'red']);
		$create = static fn (array $values): int => TestDatabase::insert(FamilyProposalTableMap::TABLE_NAME, $values + [
			FamilyProposalTableMap::COL_FAMILY_ID => $id,
			FamilyProposalTableMap::COL_DELETED => 0,
		]);
		$olderId = $create([
			FamilyProposalTableMap::COL_BABYSITTER_ID => $babysitterId,
			FamilyProposalTableMap::COL_STATUS => self::Second,
			FamilyProposalTableMap::COL_DATE_PROPOSAL_SENDED => '2026-04-05',
			FamilyProposalTableMap::COL_DATE_STARTING_WORK => '2026-05-06',
			FamilyProposalTableMap::COL_NOTICE => 'Chce Annu & nikoho iného',
		]);
		$newerId = $create([FamilyProposalTableMap::COL_BABYSITTER_ID => 0, FamilyProposalTableMap::COL_STATUS => 0]);

		$document = $this->renderDetail($id, 'proposals');
		$box = $document->querySelector('form#frm-createFamilyProposalForm')?->closest('.divone');
		self::assertNotNull($box);

		self::assertSame($type === FamilyType::PROJECT ? 'Návrhy pracovníkov' : 'Návrhy opatrovateliek', $this->text($box->querySelector('h3')));
		self::assertSame($type === FamilyType::PROJECT ? 'Pracovník' : 'Opatrovateľka', $this->text($this->findAll($box, 'th')[3]));
		self::assertSame([
			['', null, '', '', '', null, '', '/proposal/update/' . $newerId],
			[
				'Odmietnutý', 'red', '5.4.2026', '6.5.2026', 'Anna Starostlivá', '/babysitter/update/' . $babysitterId,
				'Chce Annu & nikoho iného', '/proposal/update/' . $olderId,
			],
		], array_map(function (Element $row): array {
			[$status, $sent, $start, $babysitter, $notice, $button] = $this->findAll($row, 'td');

			return [
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
				$this->text($sent),
				$this->text($start),
				$this->text($babysitter),
				$this->readLink($babysitter),
				$this->text($notice),
				$this->readLink($button),
			];
		}, $this->findAll($box, 'tbody tr')));
	}

	#[DataProvider('types')]
	public function testDocumentTabsKeepTheHeaderOfTheRecord(FamilyType $type): void
	{
		$id = $this->createFullRow($type);

		foreach (['contracts', 'orders'] as $tab) {
			self::assertSame(['Eva & Ján Plná', 'KN-7'], $this->readHeader($this->renderDetail($id, $tab)), $tab);
		}
	}

	/** Only a role that may delete sees the button, and only while the family has no turnus. */
	public function testDeleteButtonDependsOnTheRoleAndOnTurnuses(): void
	{
		$freeId = $this->createRow(FamilyType::FAMILY);
		$usedId = $this->createRow(FamilyType::FAMILY);
		TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $usedId]);
		$hasButton = fn (int $id): bool => $this->renderDetail($id)->querySelector('form#frm-deleteFamilyForm') !== null;

		self::assertFalse($hasButton($freeId));

		$this->logout();
		$this->loginAs(UserRole::CEO);
		self::assertTrue($hasButton($freeId));
		self::assertFalse($hasButton($usedId));
	}

	#[DataProvider('types')]
	public function testDeletedAndUnknownRecordIsNotFound(FamilyType $type): void
	{
		foreach ([$this->createRow($type, [FamilyTableMap::COL_DELETED => 1]), 999999] as $id) {
			try {
				$this->runPresenter('Admin:Family', ['action' => 'update', 'id' => $id]);
				self::fail('Record ' . $id . ' must not be found.');
			} catch (BadRequestException $exception) {
				self::assertSame(404, $exception->getCode());
			}
		}
	}

	public function testGuestDoesNotOpenTheDetail(): void
	{
		$id = $this->createRow(FamilyType::FAMILY);
		$this->logout();

		$response = $this->runPresenter('Admin:Family', ['action' => 'update', 'id' => $id]);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame('/login/', parse_url($response->getUrl(), PHP_URL_PATH));
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createRow(FamilyType $type, array $overrides = []): int
	{
		return TestDatabase::createFamily($overrides + [FamilyTableMap::COL_TYPE => $type->value]);
	}

	/** Every field shown in the detail has its own value, so two swapped ones do not go unnoticed. */
	private function createFullRow(FamilyType $type): int
	{
		$partnerId = TestDatabase::createPartner();
		self::assertSame(1, $partnerId);

		return $this->createRow($type, [
			FamilyTableMap::COL_CLIENT_NUMBER => 'KN-7',
			FamilyTableMap::COL_NAME => 'Eva & Ján',
			FamilyTableMap::COL_SURNAME => 'Plná',
			FamilyTableMap::COL_STREET => 'Hlavná',
			FamilyTableMap::COL_STREET_NUMBER => '12/A',
			FamilyTableMap::COL_PSC => '81101',
			FamilyTableMap::COL_CITY => 'Bratislava',
			FamilyTableMap::COL_STATE => $this->germanyId,
			FamilyTableMap::COL_PHONE => '+421 900 111 222',
			FamilyTableMap::COL_PERSON_EMAIL => 'klara@example.test',
			FamilyTableMap::COL_DATE_START => '2026-02-20',
			FamilyTableMap::COL_DATE_TO => '2026-12-31',
			FamilyTableMap::COL_STATUS => self::Second,
			FamilyTableMap::COL_PERSON_NAME => 'Klára',
			FamilyTableMap::COL_PERSON_SURNAME => 'Kontaktná',
			FamilyTableMap::COL_PERSON_PHONE => '+421 900 333 444',
			FamilyTableMap::COL_NOTICE => 'Poznámka k rodine',
			FamilyTableMap::COL_BILLING => 'Fakturovať firme',
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_USER_ID => 1,
			FamilyTableMap::COL_ACQUIRED_BY_USER_ID => $this->managerId,
			FamilyTableMap::COL_ORDER_STATUS => 1,
			FamilyTableMap::COL_CONTRACT_STATUS => self::Second,
			FamilyTableMap::COL_PATIENT_PHONE => '+421 900 555 666',
			FamilyTableMap::COL_COMPANY_NAME => 'Firma & syn',
			FamilyTableMap::COL_EMPLOYER => 'Zamestnávateľ s.r.o.',
			FamilyTableMap::COL_ACCOMMODATION_ADDRESS => 'Ubytovňa 5',
			FamilyTableMap::COL_DE_PROJECT_NUMBER => 'DE-77',
			FamilyTableMap::COL_PROJECT_DESCRIPTION => 'Popis & plán',
			FamilyTableMap::COL_PROJECT_POSITIONS => 'Dva murári',
			FamilyTableMap::COL_PROJECT_AVAILABLE_POSITIONS => '2 miesta',
			FamilyTableMap::COL_WORK_STATUS_STAFF => 1,
		]);
	}

	private function otherType(FamilyType $type): FamilyType
	{
		return $type === FamilyType::FAMILY ? FamilyType::PROJECT : FamilyType::FAMILY;
	}

	private function listLink(FamilyType $type): string
	{
		return $type === FamilyType::FAMILY ? '/family' : '/project';
	}

	private function listTitle(FamilyType $type): string
	{
		return $type === FamilyType::FAMILY ? 'Zoznam rodín' : 'Zoznam projektov';
	}

	/**
	 * @param array<string, int|string> $filter
	 */
	private function renderList(FamilyType $type, array $filter = []): Element
	{
		return $this->renderDocument($type === FamilyType::FAMILY ? 'Admin:Family' : 'Admin:Project', $filter);
	}

	private function renderDetail(int $id, string $tab = 'main'): Element
	{
		return $this->renderDocument('Admin:Family', ['action' => 'update', 'id' => $id, 'tab' => $tab]);
	}

	/** The first letter is read from the address, not from the parameters of the action. */
	private function openAddress(string $query): void
	{
		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(new UrlScript('https://opatrovatelky.local/?' . $query)));
	}

	private function findList(Element $document): Element
	{
		// The side panels of the layout have tables of their own.
		$lists = array_values(array_filter(
			$this->findAll($document, '.tableone'),
			static fn (Element $table): bool => $table->closest('.offcanvas') === null,
		));
		self::assertCount(1, $lists);

		return $lists[0];
	}

	private function readTitle(Element $document): string
	{
		return $this->text($this->findList($document)->querySelector('.tableone-title'));
	}

	/**
	 * @return list<string>
	 */
	private function readNames(Element $document): array
	{
		return array_map($this->text(...), $this->findAll($this->findList($document), 'a.titleLink'));
	}

	/**
	 * @return list<list<string|null>> number, name, link, flag, its link, e-mail, its link, partner, its link,
	 *     manager, colour, its link, status, colour, its link
	 */
	private function readList(Element $document): array
	{
		return array_map(function (Element $row): array {
			[$number, $name, $flag, $email, $partner, $manager, $status, $button] = $this->findAll($row, 'td');
			self::assertSame($this->readLink($name), $this->readLink($button));

			return [
				$this->text($number),
				$this->text($name),
				$this->readLink($name),
				basename((string) $flag->querySelector('img')?->getAttribute('src')),
				$this->readLink($flag),
				$this->text($email),
				$this->readLink($email),
				$this->text($partner),
				$this->readLink($partner),
				$this->text($manager),
				$this->readColor($manager->querySelector('.badge')),
				$this->readLink($manager),
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
				$this->readLink($status),
			];
		}, $this->findAll($this->findList($document), 'tbody tr'));
	}

	/**
	 * @return list<array{string, string|null}> label of the page and its address, null for the current one
	 */
	private function readPages(Element $document): array
	{
		return array_map(
			fn (Element $page): array => [$this->text($page), $page->getAttribute('href')],
			$this->findAll($document, '.pagination .page-link'),
		);
	}

	/**
	 * @return list<string> name and client number shown above the forms
	 */
	private function readHeader(Element $document): array
	{
		return array_map(
			static fn (Element $input): string => (string) $input->getAttribute('value'),
			array_slice($this->findAll($document, '.divone input[disabled]'), 0, 2),
		);
	}

	/**
	 * @return array<string, string> controls of the form in the order of the page, without those Nette adds itself
	 */
	private function readForm(Element $document, string $name): array
	{
		$form = $document->querySelector('form#frm-' . $name);
		self::assertNotNull($form, $name);

		$values = ['id' => (string) $form->querySelector('input[name=id]')?->getAttribute('value')];
		foreach ($this->findAll($form, 'input[type=text], select, textarea') as $control) {
			$values[(string) $control->getAttribute('name')] = match (strtolower($control->localName)) {
				'select' => (string) $control->querySelector('option[selected]')?->getAttribute('value'),
				'textarea' => (string) $control->textContent,
				default => (string) $control->getAttribute('value'),
			};
		}

		return $values;
	}

	/**
	 * @return list<Element>
	 */
	private function findTurnusTables(Element $document): array
	{
		$box = $document->querySelector('form#frm-createFamilyTurnusForm')?->closest('.divone');
		self::assertNotNull($box);

		return $this->findAll($box, 'table');
	}

	/**
	 * @return list<list<string|null>> row colour, tooltip, status, colour, from, to, family, link, babysitter, link,
	 *     position (a project only), link to the turnus
	 */
	private function readTurnuses(Element $table): array
	{
		return array_map(function (Element $row): array {
			$cells = $this->findAll($row, 'td');
			$button = array_pop($cells);
			self::assertNotNull($button);
			[$status, $from, $to, $family, $babysitter] = $cells;

			return [
				$this->readColor($row),
				$row->getAttribute('data-bs-title'),
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
				$this->text($from),
				$this->text($to),
				$this->text($family),
				$this->readLink($family),
				$this->text($babysitter),
				$this->readLink($babysitter),
				...array_map($this->text(...), array_slice($cells, 5)),
				$this->readLink($button),
			];
		}, $this->findAll($table, 'tbody tr'));
	}

	private function readLink(Element $cell): ?string
	{
		return $cell->querySelector('a')?->getAttribute('href');
	}
}
