<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusBabysitterTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\StatusPartnerTableMap;
use App\Model\Table\TurnusTableMap;
use Dom\Element;
use Nette\Application\BadRequestException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * Renders the list and the detail of partners and agencies with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 *
 * Both tables have the same columns, so PartnerTableMap describes an agency as well.
 */
final class CompanyRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;

	private const string Partner = 'partner';
	private const string Agency = 'agency';

	private const int Slovakia = 1;
	private const int Second = 2;

	private const string Green = '#198754';
	private const string Red = '#dc3545';

	private int $germanyId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->germanyId = TestDatabase::createCountry([
			CountryTableMap::COL_NAME => 'Nemecko',
			CountryTableMap::COL_IMAGE => 'de.svg',
		]);
		foreach ([
			StatusPartnerTableMap::TABLE_NAME => 'Bývalý',
			StatusFamilyTableMap::TABLE_NAME => 'Pauza',
			StatusBabysitterTableMap::TABLE_NAME => 'Výpoveď',
		] as $table => $label) {
			TestDatabase::insert($table, ['id' => self::Second, 'status' => $label, 'color' => self::Red]);
		}

		$this->loginAs(UserRole::DEALER);
	}

	protected function tearDown(): void
	{
		$this->logout();

		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function modules(): iterable
	{
		yield 'partner' => [self::Partner];
		yield 'agency' => [self::Agency];
	}

	#[DataProvider('modules')]
	public function testListShowsTheNewestCompanyFirst(string $module): void
	{
		$bareId = $this->createCompany($module, [PartnerTableMap::COL_NAME => 'Bez kontaktu', PartnerTableMap::COL_STATUS => 0]);
		$plainId = $this->createCompany($module, [
			PartnerTableMap::COL_NAME => 'Zeta & syn',
			PartnerTableMap::COL_STATE => $this->germanyId,
			PartnerTableMap::COL_WEB => 'zeta.example.test',
			PartnerTableMap::COL_PHONE => '+421 900 111 222',
			PartnerTableMap::COL_EMAIL => 'info@zeta.example.test',
		]);
		$namedId = $this->createCompany($module, [
			PartnerTableMap::COL_NAME => 'Alfa',
			PartnerTableMap::COL_STATE => $this->germanyId,
			PartnerTableMap::COL_WEB => 'https://alfa.example.test/?a=1&b=2',
			PartnerTableMap::COL_EMAIL => 'Jana & Eva <jana@alfa.example.test>',
			PartnerTableMap::COL_STATUS => self::Second,
		]);
		$this->createCompany($module, [PartnerTableMap::COL_NAME => 'Neaktívna', PartnerTableMap::COL_ACTIVE => 0]);

		$bare = ['Bez kontaktu', $this->detailLink($module, $bareId), 'empty.jpg', null, null, '', null, null, '', null];
		$plain = [
			'Zeta & syn', $this->detailLink($module, $plainId), 'de.svg',
			'zeta.example.test', 'http://zeta.example.test', '+421 900 111 222',
			'info@zeta.example.test', 'mailto:info@zeta.example.test', 'Aktívny', self::Green,
		];
		// The address in angle brackets stays in the link only.
		$named = [
			'Alfa', $this->detailLink($module, $namedId), 'de.svg',
			'https://alfa.example.test/?a=1&b=2', 'https://alfa.example.test/?a=1&b=2', '',
			'Jana & Eva', 'mailto:Jana & Eva <jana@alfa.example.test>', 'Bývalý', self::Red,
		];

		self::assertSame([$named, $plain, $bare], $this->readCompanies($module));
		self::assertSame([$plain], $this->readCompanies($module, ['status' => 1]));
		// A chosen country sorts the list by name.
		self::assertSame([$named, $plain], $this->readCompanies($module, ['country' => $this->germanyId]));
		self::assertSame([$plain], $this->readCompanies($module, ['country' => $this->germanyId, 'status' => 1]));
	}

	#[DataProvider('modules')]
	public function testChosenCountrySortsTheListByName(string $module): void
	{
		foreach (['Beta', 'Gama', 'Alfa'] as $name) {
			$this->createCompany($module, [PartnerTableMap::COL_NAME => $name]);
		}

		self::assertSame(['Alfa', 'Gama', 'Beta'], array_column($this->readCompanies($module), 0));
		self::assertSame(['Alfa', 'Beta', 'Gama'], array_column($this->readCompanies($module, ['country' => self::Slovakia]), 0));
	}

	#[DataProvider('modules')]
	public function testEmptyListSaysSo(string $module): void
	{
		$table = $this->findTable($this->renderDocument($this->presenter($module)), $this->listTitle($module));

		self::assertSame($module === self::Partner ? 'Žiadni partneri.' : 'Žiadne agentúry.', $this->text($table->querySelector('tbody')));
	}

	#[DataProvider('modules')]
	public function testDetailFillsTheForm(string $module): void
	{
		$id = $this->createCompany($module, [
			PartnerTableMap::COL_NAME => 'Firma & syn',
			PartnerTableMap::COL_STREET => 'Hlavná',
			PartnerTableMap::COL_STREET_NUMBER => '12/A',
			PartnerTableMap::COL_PSC => '81101',
			PartnerTableMap::COL_CITY => 'Bratislava',
			PartnerTableMap::COL_STATE => $this->germanyId,
			PartnerTableMap::COL_DATE_START => '2026-02-20',
			PartnerTableMap::COL_PERSON_SURNAME => 'Kontaktná',
			PartnerTableMap::COL_PERSON_NAME => 'Klára',
			PartnerTableMap::COL_ICO => '12345678',
			PartnerTableMap::COL_IC_DPH => 'SK12345678',
			PartnerTableMap::COL_WEB => 'firma.example.test',
			PartnerTableMap::COL_PHONE => '+421 900 333 444',
			PartnerTableMap::COL_EMAIL => 'Firma <firma@example.test>',
			PartnerTableMap::COL_STATUS => self::Second,
			PartnerTableMap::COL_NOTICE => 'Poznámka k firme',
		]);

		self::assertSame([
			'id' => (string) $id,
			'name' => 'Firma & syn',
			'street' => 'Hlavná',
			'streetNumber' => '12/A',
			'psc' => '81101',
			'city' => 'Bratislava',
			'dateStart' => '20.02.2026',
			'personSurname' => 'Kontaktná',
			'personName' => 'Klára',
			'ico' => '12345678',
			'icDph' => 'SK12345678',
			'web' => 'firma.example.test',
			'phone' => '+421 900 333 444',
			'email' => 'Firma <firma@example.test>',
			'state' => (string) $this->germanyId,
			'status' => '2',
			'notice' => 'Poznámka k firme',
		], $this->readForm($module, $id));
	}

	#[DataProvider('modules')]
	public function testDetailWithoutAStartDateLeavesTheFieldEmpty(string $module): void
	{
		self::assertSame('', $this->readForm($module, $this->createCompany($module))['dateStart']);
	}

	public function testPartnerDetailShowsItsFamiliesByName(): void
	{
		$partnerId = $this->createCompany(self::Partner);
		$zoraId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Zora',
			FamilyTableMap::COL_SURNAME => 'Adamova',
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
		]);
		$annaId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Anna',
			FamilyTableMap::COL_SURNAME => 'Zemanova',
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_STATE => $this->germanyId,
			FamilyTableMap::COL_STATUS => self::Second,
		]);
		TestDatabase::createFamily([FamilyTableMap::COL_PARTNER_ID => $partnerId, FamilyTableMap::COL_DELETED => 1]);
		TestDatabase::createFamily();

		$document = $this->renderDetail(self::Partner, $partnerId);

		self::assertSame([
			['Zemanova Anna', $this->detailLink('family', $annaId), 'de.svg', 'Pauza', self::Red, 'Upraviť'],
			['Adamova Zora', $this->detailLink('family', $zoraId), 'empty.jpg', 'Aktívna', self::Green, 'Upraviť'],
		], $this->readPeople($document, 'Zoznam rodín'));
		// The status of a family is a link too.
		self::assertSame(
			$this->detailLink('family', $annaId),
			$this->findTable($document, 'Zoznam rodín')->querySelector('a.filterLink')?->getAttribute('href'),
		);
	}

	public function testAgencyDetailShowsItsFamiliesBySurnameAndBabysittersByName(): void
	{
		$agencyId = $this->createCompany(self::Agency);
		$zoraId = TestDatabase::createFamily([FamilyTableMap::COL_NAME => 'Zora', FamilyTableMap::COL_SURNAME => 'Adamova']);
		$annaId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Anna',
			FamilyTableMap::COL_SURNAME => 'Zemanova',
			FamilyTableMap::COL_STATE => $this->germanyId,
			FamilyTableMap::COL_STATUS => self::Second,
		]);
		foreach ([$annaId, $zoraId, $zoraId] as $familyId) {
			TestDatabase::createTurnus([TurnusTableMap::COL_AGENCY_ID => $agencyId, TurnusTableMap::COL_FAMILY_ID => $familyId]);
		}
		$editaId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_NAME => 'Edita',
			OpatrovatelkaTableMap::COL_SURNAME => 'Adamska',
			OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId,
		]);
		$beataId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-002',
			OpatrovatelkaTableMap::COL_NAME => 'Beata',
			OpatrovatelkaTableMap::COL_SURNAME => 'Zelena',
			OpatrovatelkaTableMap::COL_COUNTRY => $this->germanyId,
			OpatrovatelkaTableMap::COL_STATUS => self::Second,
			OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId,
		]);

		$document = $this->renderDetail(self::Agency, $agencyId);

		self::assertSame([
			['Adamova Zora', $this->detailLink('family', $zoraId), 'empty.jpg', 'Aktívna', self::Green, 'Upraviť'],
			['Zemanova Anna', $this->detailLink('family', $annaId), 'de.svg', 'Pauza', self::Red, 'Upraviť'],
		], $this->readPeople($document, 'Zoznam rodín'));
		self::assertSame([
			['Zelena Beata', $this->detailLink('babysitter', $beataId), 'de.svg', 'Výpoveď', self::Red, 'Detail'],
			['Adamska Edita', $this->detailLink('babysitter', $editaId), 'empty.jpg', 'Aktívna', self::Green, 'Detail'],
		], $this->readPeople($document, 'Zoznam opatrovateliek'));
	}

	#[DataProvider('modules')]
	public function testDetailWithoutRelatedPeopleShowsNoTable(string $module): void
	{
		$titles = array_map($this->text(...), $this->findAll($this->renderDetail($module, $this->createCompany($module)), '.tableone-title'));

		self::assertNotContains('Zoznam rodín', $titles);
		self::assertNotContains('Zoznam opatrovateliek', $titles);
	}

	#[DataProvider('modules')]
	public function testInactiveAndUnknownCompanyIsNotFound(string $module): void
	{
		$inactiveId = $this->createCompany($module, [PartnerTableMap::COL_ACTIVE => 0]);

		foreach ([$inactiveId, 999999] as $id) {
			$this->assertDetailRejected($module, $id, 404);
		}
	}

	#[DataProvider('modules')]
	public function testRoleWithoutTheModuleDoesNotOpenTheDetail(string $module): void
	{
		$id = $this->createCompany($module);
		$this->loginAs(UserRole::DEALER_JUNIOR);

		$this->assertDetailRejected($module, $id, 403);
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createCompany(string $module, array $overrides = []): int
	{
		return $module === self::Partner ? TestDatabase::createPartner($overrides) : TestDatabase::createAgency($overrides);
	}

	private function presenter(string $module): string
	{
		return $module === self::Partner ? 'Admin:Partner' : 'Admin:Agency';
	}

	private function listTitle(string $module): string
	{
		return $module === self::Partner ? 'Zoznam partnerov' : 'Zoznam agentúr';
	}

	private function detailLink(string $module, int $id): string
	{
		return '/' . $module . '/update/' . $id;
	}

	private function renderDetail(string $module, int $id): Element
	{
		return $this->renderDocument($this->presenter($module), ['action' => 'update', 'id' => $id]);
	}

	private function findTable(Element $document, string $title): Element
	{
		$tables = array_values(array_filter(
			$this->findAll($document, '.tableone'),
			fn (Element $table): bool => $this->text($table->querySelector('.tableone-title')) === $title,
		));
		self::assertCount(1, $tables, $title);

		return $tables[0];
	}

	/**
	 * @param array<string, int> $filter
	 * @return list<list<string|null>> name, link, flag, web, web link, phone, e-mail, e-mail link, status, status colour
	 */
	private function readCompanies(string $module, array $filter = []): array
	{
		$table = $this->findTable($this->renderDocument($this->presenter($module), $filter), $this->listTitle($module));

		return array_map(function (Element $row): array {
			[, $name, $flag, $contact, $status, $button] = $this->findAll($row, 'td');
			[$web, $phone, $email] = $this->findAll($contact, 'div');
			$link = $name->querySelector('a')?->getAttribute('href');
			self::assertSame($link, $button->querySelector('a')?->getAttribute('href'));

			return [
				$this->text($name),
				$link,
				$this->readImage($flag),
				$this->readLinkText($web),
				$web->querySelector('a')?->getAttribute('href'),
				$this->text($phone),
				$this->readLinkText($email),
				$email->querySelector('a')?->getAttribute('href'),
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
			];
		}, $this->findAll($table, 'tbody tr'));
	}

	/**
	 * @return list<list<string|null>> name, link, flag, status, status colour, button
	 */
	private function readPeople(Element $document, string $title): array
	{
		return array_map(function (Element $row): array {
			[, $name, $flag, $status, $button] = $this->findAll($row, 'td');
			$link = $name->querySelector('a')?->getAttribute('href');
			self::assertSame($link, $button->querySelector('a')?->getAttribute('href'));

			return [
				$this->text($name),
				$link,
				$this->readImage($flag),
				$this->text($status),
				$this->readColor($status->querySelector('.badge')),
				$this->text($button),
			];
		}, $this->findAll($this->findTable($document, $title), 'tbody tr'));
	}

	/**
	 * @return array<string, string>
	 */
	private function readForm(string $module, int $id): array
	{
		$form = $this->renderDetail($module, $id)->querySelector('form.' . $module . '-update-form');
		self::assertNotNull($form);

		$values = ['id' => (string) $form->querySelector('input[name=id]')?->getAttribute('value')];
		foreach ($this->findAll($form, 'input[type=text]') as $input) {
			$values[(string) $input->getAttribute('name')] = (string) $input->getAttribute('value');
		}
		foreach (['state', 'status'] as $select) {
			$values[$select] = (string) $form->querySelector('select[name=' . $select . '] option[selected]')?->getAttribute('value');
		}
		$values['notice'] = (string) $form->querySelector('textarea[name=notice]')?->textContent;

		return $values;
	}

	private function readImage(Element $cell): string
	{
		return basename((string) $cell->querySelector('img')?->getAttribute('src'));
	}

	private function readLinkText(Element $box): ?string
	{
		$link = $box->querySelector('a');

		return $link === null ? null : $this->text($link);
	}

	private function assertDetailRejected(string $module, int $id, int $code): void
	{
		try {
			$this->runPresenter($this->presenter($module), ['action' => 'update', 'id' => $id]);
			self::fail($module . ' ' . $id . ' must end with ' . $code . '.');
		} catch (BadRequestException $exception) {
			self::assertSame($code, $exception->getCode());
		}
	}
}
