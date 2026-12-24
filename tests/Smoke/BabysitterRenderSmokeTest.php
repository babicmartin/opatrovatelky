<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Security\Authorization\AuthorizatorFactory;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\BabysitterDiseaseTableMap;
use App\Model\Table\BabysitterPositionPreferenceTableMap;
use App\Model\Table\BabysitterQualificationTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\StatusFaTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use DateTimeImmutable;
use Dom\Element;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Http\Request as HttpRequest;
use Nette\Http\UrlScript;
use Nette\Security\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * Renders the list and the detail of babysitters and workers with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class BabysitterRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;

	private const int Austria = 2;
	private const int PaidInvoice = 3;

	/** Codelist => column with the label. They get items up to 9, so every field can hold a value of its own. */
	private const array Codelists = [
		'sn_pohlavie' => 'pohlavie',
		'sn_select_accommodation_type' => 'accommodation_type',
		'sn_select_driving_licence' => 'slovak',
		'sn_select_education' => 'slovak',
		'sn_select_language' => 'slovak',
		'sn_select_smoker' => 'slovak',
		'sn_select_working_status' => 'slovak',
		'sn_select_yes_no' => 'status',
		'sn_status_babysitters' => 'status',
	];

	private const string Red = '#dc3545';
	private const string Green = '#198754';
	private const string Highlight = '#d6f2fa';

	private int $germanyId;
	private int $agencyId;
	private int $contactUserId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->germanyId = TestDatabase::createCountry([
			CountryTableMap::COL_NAME => 'Nemecko',
			CountryTableMap::COL_IMAGE => 'de.svg',
		]);
		foreach (self::Codelists as $table => $labelColumn) {
			$rows = [];
			for ($id = $this->getDatabase()->table($table)->max('id') + 1; $id <= 9; $id++) {
				$rows[] = ['id' => $id, $labelColumn => 'Položka ' . $id] + ($table === 'sn_status_babysitters' ? ['color' => self::Red] : []);
			}
			$this->getDatabase()->table($table)->insert($rows);
		}
		TestDatabase::insert(StatusFaTableMap::TABLE_NAME, ['id' => self::PaidInvoice, 'status' => 'Uhradená', 'color' => self::Green]);
		$this->agencyId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Agentúra s naozaj dlhým menom']);

		$this->loginAs(UserRole::CEO);
		$this->contactUserId = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'prvy.kontakt@example.test']);
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');

		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{PersonType}>
	 */
	public static function types(): iterable
	{
		yield 'babysitter' => [PersonType::BABYSITTER];
		yield 'worker' => [PersonType::WORKER];
	}

	#[DataProvider('types')]
	public function testListShowsTheNewestRowFirst(PersonType $type): void
	{
		$birthday = new DateTimeImmutable('today')->modify('-40 years');
		$bareId = $this->createPerson($type, [
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP-1',
			OpatrovatelkaTableMap::COL_SURNAME => 'Bez údajov',
			OpatrovatelkaTableMap::COL_COUNTRY => 0,
			OpatrovatelkaTableMap::COL_STATUS => 0,
			OpatrovatelkaTableMap::COL_BIRTHDAY => null,
		]);
		$youngerId = $this->createPerson($type, [
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP-2',
			OpatrovatelkaTableMap::COL_SURNAME => 'Zajtra oslavuje',
			OpatrovatelkaTableMap::COL_BIRTHDAY => $birthday->modify('+1 day')->format('Y-m-d'),
		]);
		$fullId = $this->createPerson($type, [
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP-3',
			OpatrovatelkaTableMap::COL_NAME => 'Eva & Ján',
			OpatrovatelkaTableMap::COL_SURNAME => 'Plná',
			OpatrovatelkaTableMap::COL_BIRTHDAY => $birthday->format('Y-m-d'),
			OpatrovatelkaTableMap::COL_POHLAVIE => 2,
			OpatrovatelkaTableMap::COL_COUNTRY => $this->germanyId,
			OpatrovatelkaTableMap::COL_AGENCY_ID => $this->agencyId,
			OpatrovatelkaTableMap::COL_STATUS => 2,
		]);
		$this->createPerson($type, [OpatrovatelkaTableMap::COL_SURNAME => 'Neaktívna', OpatrovatelkaTableMap::COL_ACTIVE => 0]);
		$this->createPerson($this->otherType($type), [OpatrovatelkaTableMap::COL_SURNAME => 'Iný typ']);
		TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_SURNAME => 'Bez typu', OpatrovatelkaTableMap::COL_TYPE => 0]);

		$document = $this->renderList($type);

		self::assertSame([
			['OP-3', '/img/empty.jpg', 'Plná Eva & Ján', '/babysitter/update/' . $fullId, '40', 'Muž', '/img/country/de.svg', 'Agentúra s naozaj', 'Položka 2', self::Red],
			['OP-2', '/img/empty.jpg', 'Zajtra oslavuje Anna', '/babysitter/update/' . $youngerId, '39', '', '/img/empty.jpg', '', 'Aktívna', self::Green],
			['OP-1', '/img/empty.jpg', 'Bez údajov Anna', '/babysitter/update/' . $bareId, '-', '', '/img/empty.jpg', '', '', null],
		], $this->readList($document));
		self::assertSame($this->listTitle($type) . ' (3)', $this->readTitle($document));
	}

	#[DataProvider('types')]
	public function testEachFilterKeepsOnlyTheMatchingRow(PersonType $type): void
	{
		$this->createPerson($type, [
			OpatrovatelkaTableMap::COL_SURNAME => 'Hľadaná',
			OpatrovatelkaTableMap::COL_COUNTRY => $this->germanyId,
			OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS => 4,
			OpatrovatelkaTableMap::COL_WORKING_STATUS => 5,
			OpatrovatelkaTableMap::COL_POHLAVIE => 6,
			OpatrovatelkaTableMap::COL_DRIVING_LICENCE => 7,
			OpatrovatelkaTableMap::COL_SMOKER => 8,
			OpatrovatelkaTableMap::COL_AGENCY_ID => $this->agencyId,
			OpatrovatelkaTableMap::COL_STATUS => 9,
		]);
		$this->createPerson($type, [OpatrovatelkaTableMap::COL_SURNAME => 'Ostatná']);
		$filters = [
			'country' => $this->germanyId, 'language' => 4, 'gender' => 6, 'driver' => 7,
			'smoker' => 8, 'agency' => $this->agencyId, 'status' => 9,
		];

		foreach ($filters as $name => $value) {
			self::assertSame(['Hľadaná Anna'], $this->readNames($this->renderList($type, [$name => $value])), $name);
			// Zero is a filter too: rows without the value.
			$withoutValue = in_array($name, ['country', 'status'], true) ? [] : ['Ostatná Anna'];
			self::assertSame($withoutValue, $this->readNames($this->renderList($type, [$name => 0])), $name . ' = 0');
		}

		// These two have a hyphen in the address, so they are not parameters of the action.
		foreach (['working-status=5' => 'Hľadaná', 'working-status=0' => 'Ostatná', 'first-letter=H' => 'Hľadaná', 'first-letter=O' => 'Ostatná'] as $query => $surname) {
			$this->openAddress($query);
			self::assertSame([$surname . ' Anna'], $this->readNames($this->renderList($type)), $query);
		}
		$this->openAddress('working-status=&first-letter=');
		self::assertSame(['Ostatná Anna', 'Hľadaná Anna'], $this->readNames($this->renderList($type)));

		$this->openAddress('working-status=5&first-letter=H');
		self::assertSame(['Hľadaná Anna'], $this->readNames($this->renderList($type, $filters)));
		self::assertSame([], $this->readNames($this->renderList($type, ['status' => 1] + $filters)));
	}

	/** The type comes from the page, an extra parameter in the address must not change it. */
	#[DataProvider('types')]
	public function testTypeFromTheAddressIsIgnored(PersonType $type): void
	{
		$this->createPerson($type, [OpatrovatelkaTableMap::COL_SURNAME => 'Vlastná']);
		$this->createPerson($this->otherType($type), [OpatrovatelkaTableMap::COL_SURNAME => 'Cudzia']);
		$this->openAddress('type=' . $this->otherType($type)->value);

		self::assertSame(['Vlastná Anna'], $this->readNames($this->renderList($type, ['type' => $this->otherType($type)->value])));
	}

	#[DataProvider('types')]
	public function testEmptyListSaysSo(PersonType $type): void
	{
		$document = $this->renderList($type);

		self::assertSame($this->listTitle($type) . ' (0)', $this->readTitle($document));
		self::assertSame(
			$type === PersonType::BABYSITTER ? 'Žiadne opatrovateľky.' : 'Žiadni pracovníci.',
			$this->text($this->findList($document)->querySelector('tbody')),
		);
	}

	#[DataProvider('types')]
	public function testPagesKeepTheFilterAndThePageAfterTheLastOneShowsTheLast(PersonType $type): void
	{
		$filter = ['country' => self::Austria, 'language' => 4, 'gender' => 6, 'driver' => 7, 'smoker' => 0, 'agency' => $this->agencyId, 'status' => 9];
		$rows = [];
		foreach (range(1, 52) as $number) {
			$rows[] = [
				OpatrovatelkaTableMap::COL_TYPE => $type->value,
				OpatrovatelkaTableMap::COL_NAME => 'Anna',
				OpatrovatelkaTableMap::COL_SURNAME => 'Osoba ' . $number,
				OpatrovatelkaTableMap::COL_COUNTRY => self::Austria,
				OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS => 4,
				OpatrovatelkaTableMap::COL_WORKING_STATUS => 5,
				OpatrovatelkaTableMap::COL_POHLAVIE => 6,
				OpatrovatelkaTableMap::COL_DRIVING_LICENCE => 7,
				OpatrovatelkaTableMap::COL_AGENCY_ID => $this->agencyId,
				OpatrovatelkaTableMap::COL_STATUS => 9,
			];
		}
		$this->getDatabase()->table(OpatrovatelkaTableMap::TABLE_NAME)->insert($rows);
		$this->createPerson($type);
		$this->openAddress('working-status=5&first-letter=O');

		$first = $this->renderList($type, $filter);
		self::assertSame($this->listTitle($type) . ' (52)', $this->readTitle($first));
		self::assertSame(
			array_map(static fn (int $number): string => 'Osoba ' . $number . ' Anna', range(52, 3)),
			$this->readNames($first),
		);
		$address = '?country=2&language=4&working-status=5&gender=6&driver=7&smoker=0&agency=' . $this->agencyId . '&status=9&first-letter=O&page=';
		self::assertSame([['«', null], ['1', null], ['2', $address . 2], ['»', $address . 2]], $this->readPages($first));

		foreach ([2, 99] as $page) {
			$last = $this->renderList($type, $filter + ['page' => $page]);
			self::assertSame($this->listTitle($type) . ' (52)', $this->readTitle($last));
			self::assertSame(['Osoba 2 Anna', 'Osoba 1 Anna'], $this->readNames($last));
			self::assertSame([['«', $address . 1], ['1', $address . 1], ['2', null], ['»', null]], $this->readPages($last));
		}
		self::assertCount(50, $this->readNames($this->renderList($type, $filter + ['page' => 0])));
	}

	#[DataProvider('types')]
	public function testMainTabFillsItsForm(PersonType $type): void
	{
		$id = $this->createFullPerson($type);
		$isBabysitter = $type === PersonType::BABYSITTER;

		$document = $this->renderDetail($id);

		self::assertSame($isBabysitter ? 'Opatrovateľka' : 'Pracovník', $this->text($document->querySelector('h1')));
		self::assertSame(['Eva & Ján Plná', 'OP-7'], $this->readHeader($document));
		self::assertSame($isBabysitter
			? ['Úvod', 'Základné informácie', 'Vzdelanie', 'Profil', 'Dokumenty', 'PDF', 'Video', 'Partnerské údaje HHS']
			: ['Úvod', 'Základné informácie', 'Vzdelanie', 'Profil', 'Odborné zameranie', 'Dokumenty', 'Video'], $this->readTabs($document, $id));
		self::assertSame([
			'id' => (string) $id,
			'type' => (string) $type->value,
			'agencyId' => (string) $this->agencyId,
			'workingStatus' => '3',
			'status' => '2',
			'firstContactUserId' => (string) $this->contactUserId,
			'blacklist' => '4',
			'notice' => 'Poznámka & plán',
		], $this->readForm($document, 'babysitterMainForm'));
	}

	#[DataProvider('types')]
	public function testInfoTabFillsTheAddress(PersonType $type): void
	{
		$id = $this->createFullPerson($type);

		self::assertSame([
			'id' => (string) $id,
			'name' => 'Eva & Ján',
			'surname' => 'Plná',
			'birthday' => '20.02.1981',
			'pohlavie' => '5',
			'country' => (string) $this->germanyId,
			'city' => 'Bratislava',
			'street' => 'Hlavná 12/A',
			'postalCode' => '81101',
			'phone' => '+421 900 111 222',
			'phone2' => '+421 900 333 444',
			'email' => 'eva@example.test',
			'height' => '168',
			'weight' => '64',
			'about' => 'O sebe',
			'requirements' => 'Požiadavky na prácu',
			'contactPersonName' => 'Klára Kontaktná',
			'contactPersonPhone' => '+421 900 555 666',
		], $this->readForm($this->renderDetail($id, 'info'), 'babysitterAddressForm'));
	}

	#[DataProvider('types')]
	public function testEducationTabFillsTheEducation(PersonType $type): void
	{
		$id = $this->createFullPerson($type);
		$document = $this->renderDetail($id, 'education');

		self::assertSame(['Eva & Ján Plná', 'OP-7'], $this->readHeader($document));
		self::assertSame([
			'id' => (string) $id,
			'education' => '6',
			'drivingLicence' => '7',
			'readyDrive' => '8',
			'languageSkills' => '9',
			'languageSkillsOther' => 'Angličtina A2',
			'course' => '2',
			'courseDetail' => 'Kurz opatrovania 2020',
		], $this->readForm($document, 'babysitterEducationForm'));
	}

	#[DataProvider('types')]
	public function testProfileTabShowsTheFieldsOfTheType(PersonType $type): void
	{
		$id = $this->createFullPerson($type);
		TestDatabase::insert(BabysitterDiseaseTableMap::TABLE_NAME, [
			BabysitterDiseaseTableMap::COL_BABYSITTER_ID => $id,
			BabysitterDiseaseTableMap::COL_DISEASE_ID => 1,
		]);
		$isBabysitter = $type === PersonType::BABYSITTER;
		$document = $this->renderDetail($id, 'profil');

		self::assertSame(['Eva & Ján Plná', 'OP-7'], $this->readHeader($document));
		self::assertSame([
			'id' => (string) $id,
			'smoker' => '2',
			'allergy' => '3',
			'allergyDetail' => 'Peľ',
			'howLongWork' => '5 rokov',
			'howLongWorkGerman' => '2 roky',
			...($isBabysitter ? ['dailyCare' => '5', 'hourlyCare' => '6'] : ['accommodationType' => '7']),
			'timeScale' => '6 týždňov',
			'workPlace' => 'Domácnosť vo Viedni',
			...($isBabysitter ? [] : ['jobPositionInterest' => 'Murár']),
			'workDescription' => 'Popis práce',
			'generalActivities' => 'Varenie',
			'ratingAgency' => 'Spoľahlivá',
			...($isBabysitter ? [] : ['workShoes' => '9', 'shoeSize' => '42', 'germanTaxId' => 'DE-123']),
		], $this->readForm($document, 'babysitterProfileForm'));
		self::assertSame($isBabysitter ? ['1'] : [], $this->readChecked($document, 'diseaseIds'));

		$labels = array_map($this->text(...), $this->findAll($document, 'form#frm-babysitterProfileForm label'));
		self::assertContains($isBabysitter ? 'Ako dlho pracuje ako opatrovateľka' : 'Prax v obore', $labels);
		self::assertContains($isBabysitter ? 'Činnosti pri opatrovanej osobe' : 'Popis pracovných pozícii', $labels);
	}

	public function testWorkProfileTabChecksTheSavedPositions(): void
	{
		$id = $this->createFullPerson(PersonType::WORKER);
		TestDatabase::insert(BabysitterQualificationTableMap::TABLE_NAME, [
			BabysitterQualificationTableMap::COL_BABYSITTER_ID => $id,
			BabysitterQualificationTableMap::COL_WORK_POSITION_ID => 1,
		]);
		TestDatabase::insert(BabysitterPositionPreferenceTableMap::TABLE_NAME, [
			BabysitterPositionPreferenceTableMap::COL_BABYSITTER_ID => $id,
			BabysitterPositionPreferenceTableMap::COL_WORK_POSITION_ID => 2,
		]);
		$document = $this->renderDetail($id, 'work-profile');

		self::assertSame(['Eva & Ján Plná', 'OP-7'], $this->readHeader($document));
		self::assertSame(['id' => (string) $id], $this->readForm($document, 'babysitterWorkProfileForm'));
		self::assertSame(['1'], $this->readChecked($document, 'qualificationIds'));
		self::assertSame(['2'], $this->readChecked($document, 'preferenceIds'));
	}

	public function testPdfTabOffersThePdfAndThePresentation(): void
	{
		$id = $this->createFullPerson(PersonType::BABYSITTER);
		$document = $this->renderDetail($id, 'pdf');

		self::assertSame(['Eva & Ján Plná', 'OP-7'], $this->readHeader($document));
		self::assertSame(['id' => (string) $id, 'profilShowContact' => '7'], $this->readForm($document, 'babysitterPdfForm'));
		self::assertNotNull($document->querySelector('form#frm-generateHhsPresentationForm'));
		self::assertNotNull($document->querySelector('#pdfGenerateBtn')?->closest('.col-xl-4'));
	}

	/**
	 * An unfilled answer is not "Nie" and an unfilled amount is not zero.
	 *
	 * @return iterable<string, array{array<string, mixed>, list<string>}>
	 */
	public static function hhsValues(): iterable
	{
		yield 'filled' => [
			[
				OpatrovatelkaTableMap::COL_HHS_START_DATE => '2027-03-15',
				OpatrovatelkaTableMap::COL_HHS_NIGHT_WORK => 1,
				OpatrovatelkaTableMap::COL_HHS_ADDITIONAL_NOTES => 'Poznámka & HHS',
				OpatrovatelkaTableMap::COL_HHS_MONTHLY_COSTS => '3500.00',
				OpatrovatelkaTableMap::COL_HHS_TRAVEL_COSTS => '340.50',
				OpatrovatelkaTableMap::COL_HHS_HOLIDAY_SUPPLEMENT => '75%/Tag',
				OpatrovatelkaTableMap::COL_HHS_CREATED_BY_NAME => 'Jana Autorka',
				OpatrovatelkaTableMap::COL_HHS_CONTACT_PHONE => '+43 1 234',
			],
			['2027-03-15', '1', 'Poznámka & HHS', '3500', '340.5', '75%/Tag', 'Jana Autorka', '+43 1 234'],
		];
		yield 'zero' => [
			[
				OpatrovatelkaTableMap::COL_HHS_NIGHT_WORK => 0,
				OpatrovatelkaTableMap::COL_HHS_ADDITIONAL_NOTES => '',
				OpatrovatelkaTableMap::COL_HHS_MONTHLY_COSTS => 0,
				OpatrovatelkaTableMap::COL_HHS_TRAVEL_COSTS => 0,
				OpatrovatelkaTableMap::COL_HHS_HOLIDAY_SUPPLEMENT => '0',
				OpatrovatelkaTableMap::COL_HHS_CREATED_BY_NAME => '',
				OpatrovatelkaTableMap::COL_HHS_CONTACT_PHONE => '',
			],
			['', '0', '', '0', '0', '0', '', ''],
		];
		yield 'empty' => [
			[
				OpatrovatelkaTableMap::COL_HHS_START_DATE => null,
				OpatrovatelkaTableMap::COL_HHS_NIGHT_WORK => null,
				OpatrovatelkaTableMap::COL_HHS_ADDITIONAL_NOTES => null,
				OpatrovatelkaTableMap::COL_HHS_MONTHLY_COSTS => null,
				OpatrovatelkaTableMap::COL_HHS_TRAVEL_COSTS => null,
				OpatrovatelkaTableMap::COL_HHS_HOLIDAY_SUPPLEMENT => null,
				OpatrovatelkaTableMap::COL_HHS_CREATED_BY_NAME => null,
				OpatrovatelkaTableMap::COL_HHS_CONTACT_PHONE => null,
			],
			['', '', '', '', '', '', '', ''],
		];
	}

	/**
	 * @param array<string, mixed> $stored
	 * @param list<string> $shown
	 */
	#[DataProvider('hhsValues')]
	public function testHhsTabKeepsUnfilledAndZeroApart(array $stored, array $shown): void
	{
		$id = $this->createFullPerson(PersonType::BABYSITTER, $stored);
		$document = $this->renderDetail($id, 'hhs');

		self::assertSame(['Eva & Ján Plná', 'OP-7'], $this->readHeader($document));
		self::assertSame(['id' => (string) $id] + array_combine([
			'hhs_start_date', 'hhs_night_work', 'hhs_additional_notes', 'hhs_monthly_costs',
			'hhs_travel_costs', 'hhs_holiday_supplement', 'hhs_created_by_name', 'hhs_contact_phone',
		], $shown), $this->readForm($document, 'hhsForm'));
	}

	public function testWorkerHasNoHhsTab(): void
	{
		$document = $this->renderDetail($this->createPerson(PersonType::WORKER), 'hhs');

		self::assertNull($document->querySelector('form#frm-hhsForm'));
		self::assertNotNull($document->querySelector('form#frm-babysitterMainForm'));
	}

	#[DataProvider('types')]
	public function testFileTabsKeepTheHeaderOfThePerson(PersonType $type): void
	{
		$id = $this->createFullPerson($type);

		foreach (['documents', 'video'] as $tab) {
			self::assertSame(['Eva & Ján Plná', 'OP-7'], $this->readHeader($this->renderDetail($id, $tab)), $tab);
		}
	}

	#[DataProvider('types')]
	public function testPersonWithoutValuesHasEmptyFields(PersonType $type): void
	{
		$id = $this->createPerson($type, [
			OpatrovatelkaTableMap::COL_NAME => null,
			OpatrovatelkaTableMap::COL_SURNAME => null,
			OpatrovatelkaTableMap::COL_BIRTHDAY => null,
			OpatrovatelkaTableMap::COL_SHOE_SIZE => null,
			OpatrovatelkaTableMap::COL_WORK_SHOES => null,
			OpatrovatelkaTableMap::COL_ACCOMMODATION_TYPE => null,
		]);

		$address = $this->readForm($this->renderDetail($id, 'info'), 'babysitterAddressForm');
		self::assertSame(['', '', '', '0'], [$address['name'], $address['surname'], $address['birthday'], $address['height']]);
		if ($type === PersonType::WORKER) {
			$profile = $this->readForm($this->renderDetail($id, 'profil'), 'babysitterProfileForm');
			self::assertSame(['', '0', '0'], [$profile['shoeSize'], $profile['workShoes'], $profile['accommodationType']]);
		}
	}

	#[DataProvider('types')]
	public function testMainTabShowsTurnusesWithoutADateFirstThenTheNewest(PersonType $type): void
	{
		$isBabysitter = $type === PersonType::BABYSITTER;
		$id = $this->createPerson($type, [OpatrovatelkaTableMap::COL_SURNAME => 'Starostlivá']);
		$family = [
			FamilyTableMap::COL_NAME => 'Eva',
			FamilyTableMap::COL_SURNAME => 'Rodinná',
			FamilyTableMap::COL_STATE => $this->germanyId,
			FamilyTableMap::COL_DE_PROJECT_NUMBER => 'DE-77',
		];
		$familyId = TestDatabase::createFamily($family);
		$deletedFamilyId = TestDatabase::createFamily([FamilyTableMap::COL_DELETED => 1] + $family);
		$turnus = [TurnusTableMap::COL_BABYSITTER_ID => $id, TurnusTableMap::COL_FAMILY_ID => $familyId, TurnusTableMap::COL_INVOICE_STATUS => self::PaidInvoice];
		$olderId = TestDatabase::createTurnus([
			TurnusTableMap::COL_WORK_POSITION_ID => 1,
			TurnusTableMap::COL_INVOICE_STATUS => 0,
			TurnusTableMap::COL_DATE_FROM => '2026-01-05',
			TurnusTableMap::COL_DATE_TO => '2026-02-06',
		] + $turnus);
		$newerId = TestDatabase::createTurnus([
			TurnusTableMap::COL_WORK_POSITION_ID => 2,
			TurnusTableMap::COL_INVOICE_STATUS => 1,
			TurnusTableMap::COL_STATUS => 2,
			TurnusTableMap::COL_DATE_FROM => '2026-03-01',
			TurnusTableMap::COL_DATE_TO => null,
		] + $turnus);
		$sameDayId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $deletedFamilyId,
			TurnusTableMap::COL_DATE_FROM => '2026-03-01',
			TurnusTableMap::COL_STATUS => 0,
		] + $turnus);
		$undatedId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => 0,
			TurnusTableMap::COL_DATE_FROM => null,
			TurnusTableMap::COL_DATE_TO => null,
		] + $turnus);
		TestDatabase::createTurnus([TurnusTableMap::COL_DELETED => 1] + $turnus);
		TestDatabase::createTurnus([TurnusTableMap::COL_BABYSITTER_ID => $this->createPerson($type)] + $turnus);

		$name = $isBabysitter ? 'Eva Rodinná' : 'DE-77';
		$link = '/family/update/' . $familyId;
		$position = static fn (string $name): array => $isBabysitter ? [] : [$name];
		$document = $this->renderDetail($id);
		$box = $document->querySelector('form#frm-createBabysitterTurnusForm')?->closest('.divone');
		self::assertNotNull($box);

		self::assertSame($isBabysitter ? 'Evidencia opatrovania' : 'Evidencia turnusov', $this->text($box->querySelector('h3')));
		self::assertSame(
			$isBabysitter
				? ['Status', 'Od', 'Do', 'Rodina', 'Opatrovateľka', 'Možnosti']
				: ['Status', 'Od', 'Do', 'Projekt DE', 'Pracovník', 'Pozícia', 'Možnosti'],
			array_map($this->text(...), $this->findAll($box, 'th')),
		);
		self::assertSame([
			[null, null, 'Aktívny', self::Green, '', '', '', null, 'Anna Starostlivá', ...$position(''), '/turnus/update/' . $undatedId],
			[null, null, '', null, '1.3.2026', '30.6.2026', $name, null, 'Anna Starostlivá', ...$position(''), '/turnus/update/' . $sameDayId],
			[
				self::Highlight, 'Stav faktúry: Neuhradená', 'Ukončený', '#6c757d', '1.3.2026', '',
				$name, $link, 'Anna Starostlivá', ...$position('Domácnosť'), '/turnus/update/' . $newerId,
			],
			[
				self::Highlight, 'Stav faktúry: bez statusu FA', 'Aktívny', self::Green, '5.1.2026', '6.2.2026',
				$name, $link, 'Anna Starostlivá', ...$position('Opatrovanie'), '/turnus/update/' . $olderId,
			],
		], $this->readTurnuses($box));
	}

	/** An old card without a valid type is neither a babysitter nor a worker, but it has to open so that the type can be chosen. */
	public function testCardWithoutAValidTypeOpensWithoutThePartsOfEitherType(): void
	{
		$id = $this->createFullPerson(PersonType::BABYSITTER, [OpatrovatelkaTableMap::COL_TYPE => 0]);

		$document = $this->renderDetail($id);
		self::assertSame('Pracovník', $this->text($document->querySelector('h1')));
		self::assertSame(['Úvod', 'Základné informácie', 'Vzdelanie', 'Profil', 'Dokumenty', 'Video'], $this->readTabs($document, $id));
		self::assertSame('', $this->readForm($document, 'babysitterMainForm')['type']);

		$profile = $this->readForm($this->renderDetail($id, 'profil'), 'babysitterProfileForm');
		foreach (['dailyCare', 'accommodationType', 'jobPositionInterest', 'workShoes'] as $field) {
			self::assertArrayNotHasKey($field, $profile);
		}

		$pdf = $this->renderDetail($id, 'pdf');
		self::assertNull($pdf->querySelector('form#frm-generateHhsPresentationForm'));
		self::assertNotNull($pdf->querySelector('#pdfGenerateBtn')?->closest('.col-xl-8'));
	}

	/** Every real role may open babysitters, so the refusal is shown with an authorizator that takes them away from the role. */
	public function testRoleWithoutTheModuleOpensNeitherTheCardNorItsFiles(): void
	{
		$id = $this->createPerson(PersonType::BABYSITTER);
		$this->loginAs(UserRole::DEALER_JUNIOR);
		$this->openAddress('', ['Sec-Fetch-Site' => 'same-origin']);
		$card = ['action' => 'update', 'id' => $id];
		self::assertInstanceOf(TextResponse::class, $this->runPresenter('Admin:Babysitter', $card));

		$user = $this->getContainer()->getByType(User::class);
		$originalAuthorizator = $user->getAuthorizator();
		$acl = $this->getContainer()->getByType(AuthorizatorFactory::class)->create();
		$acl->deny(UserRole::DEALER_JUNIOR->value, Resource::BABYSITTER->value);
		$user->setAuthorizator($acl);
		try {
			foreach (['', 'generatePdf', 'downloadPdf', 'downloadHhsPresentation', 'generateHhsPresentationForm-submit'] as $signal) {
				try {
					$this->runPresenter('Admin:Babysitter', $card + ($signal === '' ? [] : ['do' => $signal]));
					self::fail('The card must be refused. ' . $signal);
				} catch (BadRequestException $exception) {
					self::assertSame(403, $exception->getCode(), $signal);
				}
			}
		} finally {
			// The container is shared by all tests; a replaced authorizator must not leak out of this one.
			$user->setAuthorizator($originalAuthorizator);
		}
	}

	/**
	 * @return iterable<string, array{array<string, int>, int}>
	 */
	public static function cardsWithoutAPdf(): iterable
	{
		yield 'worker' => [[OpatrovatelkaTableMap::COL_TYPE => 2], 403];
		yield 'without a type' => [[OpatrovatelkaTableMap::COL_TYPE => 0], 403];
		yield 'inactive' => [[OpatrovatelkaTableMap::COL_ACTIVE => 0], 404];
	}

	/**
	 * @param array<string, int> $values
	 */
	#[DataProvider('cardsWithoutAPdf')]
	public function testPdfAndPresentationAreRefused(array $values, int $code): void
	{
		$id = TestDatabase::createBabysitter($values);
		$this->openAddress('', ['Sec-Fetch-Site' => 'same-origin']);

		foreach (['generatePdf', 'downloadPdf', 'downloadHhsPresentation'] as $signal) {
			try {
				$this->runPresenter('Admin:Babysitter', ['action' => 'update', 'id' => $id, 'do' => $signal]);
				self::fail($signal . ' must be refused.');
			} catch (BadRequestException $exception) {
				self::assertSame($code, $exception->getCode(), $signal);
			}
		}
	}

	#[DataProvider('types')]
	public function testInactiveAndUnknownPersonIsNotFound(PersonType $type): void
	{
		foreach ([$this->createPerson($type, [OpatrovatelkaTableMap::COL_ACTIVE => 0]), 999999] as $id) {
			try {
				$this->runPresenter('Admin:Babysitter', ['action' => 'update', 'id' => $id]);
				self::fail('Person ' . $id . ' must not be found.');
			} catch (BadRequestException $exception) {
				self::assertSame(404, $exception->getCode());
			}
		}
	}

	public function testGuestDoesNotOpenTheDetail(): void
	{
		$id = $this->createPerson(PersonType::BABYSITTER);
		$this->logout();

		$response = $this->runPresenter('Admin:Babysitter', ['action' => 'update', 'id' => $id]);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame('/login/', parse_url($response->getUrl(), PHP_URL_PATH));
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createPerson(PersonType $type, array $overrides = []): int
	{
		return TestDatabase::createBabysitter($overrides + [OpatrovatelkaTableMap::COL_TYPE => $type->value]);
	}

	/**
	 * Every field shown in one form has its own value, so two swapped ones do not go unnoticed.
	 *
	 * @param array<string, mixed> $overrides
	 */
	private function createFullPerson(PersonType $type, array $overrides = []): int
	{
		return $this->createPerson($type, $overrides + [
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP-7',
			OpatrovatelkaTableMap::COL_NAME => 'Eva & Ján',
			OpatrovatelkaTableMap::COL_SURNAME => 'Plná',
			OpatrovatelkaTableMap::COL_POHLAVIE => 5,
			OpatrovatelkaTableMap::COL_COUNTRY => $this->germanyId,
			OpatrovatelkaTableMap::COL_STATUS => 2,
			OpatrovatelkaTableMap::COL_BIRTHDAY => '1981-02-20',
			OpatrovatelkaTableMap::COL_SMOKER => 2,
			OpatrovatelkaTableMap::COL_HEIGHT => 168,
			OpatrovatelkaTableMap::COL_WEIGHT => 64,
			OpatrovatelkaTableMap::COL_PHONE => '+421 900 111 222',
			OpatrovatelkaTableMap::COL_PHONE2 => '+421 900 333 444',
			OpatrovatelkaTableMap::COL_EMAIL => 'eva@example.test',
			OpatrovatelkaTableMap::COL_DRIVING_LICENCE => 7,
			OpatrovatelkaTableMap::COL_CITY => 'Bratislava',
			OpatrovatelkaTableMap::COL_STREET => 'Hlavná 12/A',
			OpatrovatelkaTableMap::COL_POSTAL_CODE => '81101',
			OpatrovatelkaTableMap::COL_WORKING_STATUS => 3,
			OpatrovatelkaTableMap::COL_AGENCY_ID => $this->agencyId,
			OpatrovatelkaTableMap::COL_CONTACT_PERSON_NAME => 'Klára Kontaktná',
			OpatrovatelkaTableMap::COL_CONTACT_PERSON_PHONE => '+421 900 555 666',
			OpatrovatelkaTableMap::COL_REQUIREMENTS => 'Požiadavky na prácu',
			OpatrovatelkaTableMap::COL_NOTICE => 'Poznámka & plán',
			OpatrovatelkaTableMap::COL_BLACKLIST => 4,
			OpatrovatelkaTableMap::COL_FIRST_CONTACT_USER_ID => $this->contactUserId,
			OpatrovatelkaTableMap::COL_ABOUT => 'O sebe',
			OpatrovatelkaTableMap::COL_ALLERGY => 3,
			OpatrovatelkaTableMap::COL_ALLERGY_DETAIL => 'Peľ',
			OpatrovatelkaTableMap::COL_EDUCATION => 6,
			OpatrovatelkaTableMap::COL_COURSE => 2,
			OpatrovatelkaTableMap::COL_COURSE_DETAIL => 'Kurz opatrovania 2020',
			OpatrovatelkaTableMap::COL_READY_DRIVE => 8,
			OpatrovatelkaTableMap::COL_HOW_LONG_WORK => '5 rokov',
			OpatrovatelkaTableMap::COL_HOW_LONG_WORK_GERMAN => '2 roky',
			OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS => 9,
			OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS_OTHER => 'Angličtina A2',
			OpatrovatelkaTableMap::COL_DAILY_CARE => 5,
			OpatrovatelkaTableMap::COL_HOURLY_CARE => 6,
			OpatrovatelkaTableMap::COL_TIME_SCALE => '6 týždňov',
			OpatrovatelkaTableMap::COL_WORK_PLACE => 'Domácnosť vo Viedni',
			OpatrovatelkaTableMap::COL_WORK_DESCRIPTION => 'Popis práce',
			OpatrovatelkaTableMap::COL_GENERAL_ACTIVITIES => 'Varenie',
			OpatrovatelkaTableMap::COL_RATING_AGENCY => 'Spoľahlivá',
			OpatrovatelkaTableMap::COL_PROFIL_SHOW_CONTACT => 7,
			OpatrovatelkaTableMap::COL_JOB_POSITION_INTEREST => 'Murár',
			OpatrovatelkaTableMap::COL_WORK_SHOES => 9,
			OpatrovatelkaTableMap::COL_SHOE_SIZE => 42,
			OpatrovatelkaTableMap::COL_GERMAN_TAX_ID => 'DE-123',
			OpatrovatelkaTableMap::COL_ACCOMMODATION_TYPE => 7,
		]);
	}

	private function otherType(PersonType $type): PersonType
	{
		return $type === PersonType::BABYSITTER ? PersonType::WORKER : PersonType::BABYSITTER;
	}

	private function listTitle(PersonType $type): string
	{
		return $type === PersonType::BABYSITTER ? 'Zoznam opatrovateliek' : 'Zoznam pracovníkov';
	}

	/**
	 * @param array<string, int|string> $filter
	 */
	private function renderList(PersonType $type, array $filter = []): Element
	{
		return $this->renderDocument($type === PersonType::BABYSITTER ? 'Admin:Babysitter' : 'Admin:Worker', $filter);
	}

	private function renderDetail(int $id, string $tab = 'main'): Element
	{
		return $this->renderDocument('Admin:Babysitter', ['action' => 'update', 'id' => $id, 'tab' => $tab]);
	}

	/**
	 * @param array<string, string> $headers
	 */
	private function openAddress(string $query, array $headers = []): void
	{
		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(new UrlScript('https://opatrovatelky.local/?' . $query), headers: $headers));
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
	 * @return list<list<string|null>> number, photo, name, link, age, gender, flag, agency, status, colour
	 */
	private function readList(Element $document): array
	{
		return array_map(function (Element $row): array {
			[$number, $photo, $name, $age, $gender, $flag, $agency, $status, $button] = $this->findAll($row, 'td');
			self::assertSame($this->readLink($name), $this->readLink($button));

			return [
				$this->text($number),
				$photo->querySelector('img')?->getAttribute('src'),
				$this->text($name),
				$this->readLink($name),
				$this->text($age),
				$this->text($gender),
				$flag->querySelector('img')?->getAttribute('src'),
				$this->text($agency),
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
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
	 * @return list<string>
	 */
	private function readTabs(Element $document, int $id): array
	{
		return array_map($this->text(...), $this->findAll($document, 'a.btn[href^="/babysitter/update/' . $id . '?tab="]'));
	}

	/**
	 * @return list<string> name and client number shown next to the forms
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
		foreach ($this->findAll($form, 'input[type=text], input[type=date], input[type=tel], select, textarea') as $control) {
			$values[(string) $control->getAttribute('name')] = match (strtolower($control->localName)) {
				'select' => (string) $control->querySelector('option[selected]')?->getAttribute('value'),
				'textarea' => (string) $control->textContent,
				default => (string) $control->getAttribute('value'),
			};
		}

		return $values;
	}

	/**
	 * @return list<string> values of the checked items
	 */
	private function readChecked(Element $document, string $list): array
	{
		return array_map(
			static fn (Element $input): string => (string) $input->getAttribute('value'),
			$this->findAll($document, 'input[type=checkbox][name="' . $list . '[]"][checked]'),
		);
	}

	private function readLink(Element $cell): ?string
	{
		return $cell->querySelector('a')?->getAttribute('href');
	}

	/**
	 * @return list<list<string|null>> row colour, tooltip, status, colour, from, to, family, link, person,
	 *     position (a worker only), link to the turnus
	 */
	private function readTurnuses(Element $box): array
	{
		return array_map(function (Element $row): array {
			$cells = $this->findAll($row, 'td');
			$button = array_pop($cells);
			self::assertNotNull($button);
			[$status, $from, $to, $family] = $cells;
			self::assertSame($row->hasAttribute('data-bs-title') ? 'tooltip' : null, $row->getAttribute('data-bs-toggle'));

			return [
				$this->readColor($row),
				$row->getAttribute('data-bs-title'),
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
				$this->text($from),
				$this->text($to),
				$this->text($family),
				$this->readLink($family),
				...array_map($this->text(...), array_slice($cells, 4)),
				$this->readLink($button),
			];
		}, $this->findAll($box, 'tbody tr'));
	}
}
