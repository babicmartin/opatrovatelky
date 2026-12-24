<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\UserTableMap;
use Dom\Element;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;
use Tests\Support\PHPUnit\SearchSignalTrait;

/**
 * Renders the search results of the desktop and of the mobile search with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class SearchRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;
	use SearchSignalTrait;

	private const int Babysitters = 1;
	private const int Families = 2;
	private const int Partners = 3;
	private const int Agencies = 4;
	private const int FamilyContacts = 5;

	private const string Desktop = 'search-search';
	private const string Mobile = 'search-searchMobile';

	private const string Term = 'Hladan';
	private const string Green = '#198754';

	private int $austriaId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->austriaId = TestDatabase::createCountry([
			CountryTableMap::COL_NAME => 'Rakúsko',
			CountryTableMap::COL_IMAGE => 'at.svg',
		]);
		$this->loginAs(UserRole::DEALER);
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->removeSearchRequest();

		parent::tearDown();
	}

	public function testBabysitters(): void
	{
		$agencyId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Agentúra & syn']);
		$fullId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'OP-7',
			OpatrovatelkaTableMap::COL_NAME => 'Zora & Eva',
			OpatrovatelkaTableMap::COL_SURNAME => 'Hladaná',
			OpatrovatelkaTableMap::COL_BIRTHDAY => (new \DateTimeImmutable('today'))->modify('-40 years')->format('Y-m-d'),
			OpatrovatelkaTableMap::COL_POHLAVIE => 2,
			OpatrovatelkaTableMap::COL_COUNTRY => $this->austriaId,
			OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId,
		]);
		$bareId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => '',
			OpatrovatelkaTableMap::COL_NAME => 'Anna',
			OpatrovatelkaTableMap::COL_SURNAME => 'Hladaná',
			OpatrovatelkaTableMap::COL_STATUS => 0,
		]);

		[$heading, $title, $rows] = $this->searchDesktop(self::Babysitters);
		self::assertSame('Výsledky vyhľadávania - opatrovateľky', $heading);
		self::assertSame('Zoznam opatrovateliek', $title);
		self::assertSame([
			[
				'', '/img/empty.jpg', 'Hladaná Anna | /babysitter/update/' . $bareId, '-', '/babysitter?gender=0',
				'/babysitter?country=1 | /img/empty.jpg', '/babysitter?agency=0', '/babysitter?status=0', 'Upraviť | /babysitter/update/' . $bareId,
			],
			[
				'OP-7', '/img/empty.jpg', 'Hladaná Zora & Eva | /babysitter/update/' . $fullId, '40', 'Muž | /babysitter?gender=2',
				'/babysitter?country=' . $this->austriaId . ' | /img/country/at.svg', 'Agentúra & syn | /babysitter?agency=' . $agencyId,
				'Aktívna | /babysitter?status=1 | ' . self::Green, 'Upraviť | /babysitter/update/' . $fullId,
			],
		], $rows);

		self::assertSame([
			['Hladaná Anna', '/babysitter/update/' . $bareId, '/img/empty.jpg'],
			[
				'Hladaná Zora & Eva', '#OP-7', '40 r.', 'Aktívna', 'Agentúra & syn',
				'/babysitter/update/' . $fullId, '/img/empty.jpg', '/img/country/at.svg', self::Green,
			],
		], $this->searchMobile(self::Babysitters));
	}

	public function testFamiliesAndTheirContacts(): void
	{
		$partnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner s dlhším názvom']);
		$userId = TestDatabase::createUser([
			UserTableMap::COL_EMAIL => 'manager@example.test',
			UserTableMap::COL_ACRONYM => 'MN',
			UserTableMap::COL_COLOR => '#112233',
		]);
		$fullId = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => 'KN-7',
			FamilyTableMap::COL_NAME => 'Mária & Ján',
			FamilyTableMap::COL_SURNAME => 'Hladaná',
			FamilyTableMap::COL_STATE => $this->austriaId,
			FamilyTableMap::COL_PERSON_NAME => 'Klára',
			FamilyTableMap::COL_PERSON_SURNAME => 'Hladanová',
			FamilyTableMap::COL_PERSON_EMAIL => 'klara@example.test',
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_USER_ID => $userId,
		]);
		$bareId = TestDatabase::createFamily([
			FamilyTableMap::COL_CLIENT_NUMBER => '',
			FamilyTableMap::COL_NAME => 'Anna',
			FamilyTableMap::COL_SURNAME => 'Hladaan Hladan',
			FamilyTableMap::COL_PERSON_SURNAME => 'Hladanec',
			FamilyTableMap::COL_STATUS => 0,
		]);

		[$heading, $title, $rows] = $this->searchDesktop(self::Families);
		self::assertSame('Výsledky vyhľadávania - rodiny', $heading);
		self::assertSame('Zoznam rodín', $title);
		self::assertSame([
			[
				'', 'Hladaan Hladan Anna | /family/update/' . $bareId, '/family?country=1 | /img/empty.jpg', 'mailto:',
				'/family?partner=0', '/family?user=0', '/family?status=0', 'Upraviť | /family/update/' . $bareId,
			],
			[
				'KN-7', 'Hladaná Mária & Ján | /family/update/' . $fullId, '/family?country=' . $this->austriaId . ' | /img/country/at.svg',
				'klara@example.test | mailto:klara@example.test', 'Partner s dlhším | /family?partner=' . $partnerId,
				'MN | /family?user=' . $userId . ' | #112233', 'Aktívna | /family?status=1 | ' . self::Green, 'Upraviť | /family/update/' . $fullId,
			],
		], $rows);
		self::assertSame([
			['Hladaan Hladan Anna', '/family/update/' . $bareId],
			[
				'Hladaná Mária & Ján', '#KN-7', 'Aktívna', 'MN', 'Partner s dlhším názvom',
				'/family/update/' . $fullId, '/img/country/at.svg', self::Green, '#112233',
			],
		], $this->searchMobile(self::Families));

		[$heading, $title, $rows] = $this->searchDesktop(self::FamilyContacts);
		self::assertSame('Výsledky vyhľadávania - kontaktné osoby rodiny', $heading);
		self::assertSame('Zoznam rodín', $title);
		self::assertSame([
			[
				'', 'Hladaan Hladan Anna | /family/update/' . $bareId, 'Hladanec | /family/update/' . $bareId,
				'/family?status=0', 'Upraviť | /family/update/' . $bareId,
			],
			[
				'KN-7', 'Hladaná Mária & Ján | /family/update/' . $fullId, 'Hladanová Klára | /family/update/' . $fullId,
				'Aktívna | /family?status=1 | ' . self::Green, 'Upraviť | /family/update/' . $fullId,
			],
		], $rows);
		self::assertSame([
			['Hladanec', 'Rodina: Hladaan Hladan Anna', '/family/update/' . $bareId],
			['Hladanová Klára', 'Rodina: Hladaná Mária & Ján', '#KN-7', 'Aktívna', '/family/update/' . $fullId, self::Green],
		], $this->searchMobile(self::FamilyContacts));
	}

	/**
	 * @return iterable<string, array{int, string, string, string}>
	 */
	public static function companies(): iterable
	{
		yield 'partners' => [self::Partners, '/partner', 'Výsledky vyhľadávania - partneri', 'Zoznam partnerov'];
		yield 'agencies' => [self::Agencies, '/agency', 'Výsledky vyhľadávania - agentúry', 'Zoznam agentúr'];
	}

	#[DataProvider('companies')]
	public function testCompanies(int $type, string $module, string $expectedHeading, string $expectedTitle): void
	{
		$create = $type === self::Partners ? TestDatabase::createPartner(...) : TestDatabase::createAgency(...);
		$fullId = $create([
			PartnerTableMap::COL_NAME => 'Zeta & Hladaná',
			PartnerTableMap::COL_STATE => $this->austriaId,
			PartnerTableMap::COL_WEB => 'zeta.example.test',
			PartnerTableMap::COL_PHONE => '+421 900 111',
			PartnerTableMap::COL_EMAIL => 'info@zeta.example.test',
		]);
		$secureId = $create([
			PartnerTableMap::COL_NAME => 'Hladaná',
			PartnerTableMap::COL_WEB => 'https://hladana.example.test',
			PartnerTableMap::COL_STATUS => 0,
		]);
		// Only the partners have a link to the web.
		$isPartner = $type === self::Partners;

		[$heading, $title, $rows] = $this->searchDesktop($type);
		self::assertSame($expectedHeading, $heading);
		self::assertSame($expectedTitle, $title);
		self::assertSame([
			[
				'1.', 'Hladaná | ' . $module . '/update/' . $secureId, $module . '?country=1 | /img/empty.jpg',
				'https://hladana.example.test | ' . ($isPartner ? 'https://hladana.example.test | ' : '') . 'mailto:',
				$module . '?status=0', 'Upraviť | ' . $module . '/update/' . $secureId,
			],
			[
				'2.', 'Zeta & Hladaná | ' . $module . '/update/' . $fullId, $module . '?country=' . $this->austriaId . ' | /img/country/at.svg',
				'zeta.example.test +421 900 111 info@zeta.example.test | ' . ($isPartner ? 'http://zeta.example.test | ' : '') . 'mailto:info@zeta.example.test',
				'Aktívny | ' . $module . '?status=1 | ' . self::Green, 'Upraviť | ' . $module . '/update/' . $fullId,
			],
		], $rows);
		self::assertSame([
			['Hladaná', $module . '/update/' . $secureId],
			[
				'Zeta & Hladaná', 'Aktívny', '+421 900 111', 'info@zeta.example.test',
				$module . '/update/' . $fullId, 'tel:+421900111', 'mailto:info@zeta.example.test', '/img/country/at.svg', self::Green,
			],
		], $this->searchMobile($type));
	}

	public function testMobileSearchOfAllTypesShowsAPreviewOfEachSection(): void
	{
		foreach (range(1, 6) as $number) {
			TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Hladaná ' . $number]);
		}
		TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Hladaná agentúra']);

		$document = $this->renderResults(self::Mobile, null);
		$sections = array_map(fn (Element $section): array => [
			$this->text($section->querySelector('.msearch-section-title')),
			count($this->findAll($section, '.msearch-card')),
			$this->text($section->querySelector('.msearch-more')),
			$section->querySelector('.msearch-more')?->getAttribute('data-show-type'),
		], $this->findAll($document, '.msearch-section'));

		self::assertSame([
			['Rodiny 6', 5, 'Zobraziť všetky (6)', (string) self::Families],
			['Agentúry 1', 1, '', null],
		], $sections);
	}

	public function testMobileSearchWithoutAResultSaysSo(): void
	{
		$message = $this->renderResults(self::Mobile, null)->querySelector('.msearch-empty');

		self::assertSame('Nič sa nenašlo pre „' . self::Term . '“.', $this->text($message));
	}

	/**
	 * @return array{string, string, list<list<string>>} heading, title of the table and what each cell shows
	 */
	private function searchDesktop(int $type): array
	{
		$document = $this->renderResults(self::Desktop, $type);

		return [
			$this->text($document->querySelector('h1')),
			$this->text($document->querySelector('.tableone-title')),
			array_map(
				fn (Element $row): array => array_map(
					fn (Element $cell): string => implode(' | ', array_filter(
						[$this->text($cell), ...$this->describe($cell)],
						static fn (string $part): bool => $part !== '',
					)),
					$this->findAll($row, 'td'),
				),
				$this->findAll($document, 'tbody tr'),
			),
		];
	}

	/**
	 * @return list<list<string>> texts of each card, then its links, images and colours
	 */
	private function searchMobile(int $type): array
	{
		return array_map(
			fn (Element $card): array => [
				...array_map($this->text(...), $this->findAll($card, 'strong, .msearch-meta > span, .msearch-sub, .msearch-actions a')),
				...$this->describe($card),
			],
			$this->findAll($this->renderResults(self::Mobile, $type), '.msearch-card'),
		);
	}

	private function renderResults(string $signal, ?int $type): Element
	{
		$payload = $this->dispatchSearch($type, self::Term, signal: $signal);
		self::assertIsString($payload['html']);
		$document = HTMLDocument::createFromString('<!DOCTYPE html><body>' . $payload['html'], LIBXML_NOERROR, 'UTF-8');
		self::assertNotNull($document->documentElement);

		return $document->documentElement;
	}

	/**
	 * @return list<string> links, images and colours, in the order of the page
	 */
	private function describe(Element $element): array
	{
		return array_values(array_filter([
			...array_map(static fn (Element $link): string => (string) $link->getAttribute('href'), $this->findAll($element, 'a')),
			...array_map(static fn (Element $image): string => (string) $image->getAttribute('src'), $this->findAll($element, 'img')),
			...array_map(fn (Element $badge): string => (string) $this->readColor($badge), $this->findAll($element, '.badge')),
		], static fn (string $value): bool => $value !== ''));
	}
}
