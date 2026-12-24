<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\Babysitter\PersonType;
use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\SelectLanguageTableMap;
use App\Model\Table\StatusBabysitterTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\StatusPartnerTableMap;
use App\Model\Table\TurnusTableMap;
use Dom\HTMLDocument;
use Nette\Http\Request as HttpRequest;
use Nette\Http\UrlScript;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * Renders the filters above the lists with real codelists: every item, its order and the selected one.
 * PHPStan does not check names used in Latte, so a renamed key shows up only here.
 */
final class ListFilterRenderSmokeTest extends DatabaseTestCase
{
	use PresenterWorkflowTrait;

	private const int Second = 2;
	private const int Third = 3;

	private const array Countries = ['' => '---', 2 => 'Nemecko', self::Third => 'Rakúsko', 1 => 'Slovensko'];
	private const array PartnerStatuses = ['' => '---', 1 => 'Aktívny', self::Second => 'Bývalý'];
	private const array FamilyStatuses = ['' => '---', 1 => 'Aktívna', self::Second => 'Pauza'];
	private const array YesNo = ['' => '---', 2 => 'Áno', 1 => 'Nie'];

	/** In the order of the alphabet, so the ID never decides the order. */
	private const array Partners = ['' => '---', self::Second => 'Adam partner', 1 => 'Zuzana partner'];
	private const array Agencies = ['' => '---', self::Second => 'Alfa agentúra', 1 => 'Zeta agentúra'];

	protected function setUp(): void
	{
		parent::setUp();

		TestDatabase::createCountry([CountryTableMap::COL_ID => self::Third, CountryTableMap::COL_NAME => 'Rakúsko']);
		$this->addStatus(StatusPartnerTableMap::TABLE_NAME, 'Bývalý');
		$this->addStatus(StatusFamilyTableMap::TABLE_NAME, 'Pauza');
		$this->addStatus(StatusBabysitterTableMap::TABLE_NAME, 'Ukončená');
		// The level decides the order of languages, not the alphabet.
		$this->getDatabase()->table(SelectLanguageTableMap::TABLE_NAME)->where(SelectLanguageTableMap::COL_ID, 1)->update([SelectLanguageTableMap::COL_STARS => 2]);
		TestDatabase::insert(SelectLanguageTableMap::TABLE_NAME, [
			SelectLanguageTableMap::COL_ID => self::Second,
			SelectLanguageTableMap::COL_SLOVAK => 'Základná úroveň',
			SelectLanguageTableMap::COL_STARS => 1,
		]);
		foreach (['Zuzana partner', 'Adam partner'] as $name) {
			TestDatabase::createPartner([PartnerTableMap::COL_NAME => $name]);
		}
		foreach (['Zeta agentúra', 'Alfa agentúra'] as $name) {
			TestDatabase::createAgency([AgencyTableMap::COL_NAME => $name]);
		}

		$this->loginAs(UserRole::CEO);
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');

		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{string, array<string, int|string>, array<string, array{array<int|string, string>, string}>}>
	 */
	public static function lists(): iterable
	{
		$partnerFilters = [
			'filter-country' => [self::Countries, '3'],
			'filter-status' => [self::PartnerStatuses, '2'],
		];
		yield 'agencies' => ['Admin:Agency', ['country' => 3, 'status' => 2], $partnerFilters];
		yield 'partners' => ['Admin:Partner', ['country' => 3, 'status' => 2], $partnerFilters];

		$familyFilters = [
			'filter-country' => [self::Countries, '3'],
			'filter-partner' => [self::Partners, '2'],
			'filter-status' => [self::FamilyStatuses, '2'],
		];
		$familyParams = ['country' => 3, 'partner' => 2, 'status' => 2];
		yield 'families' => ['Admin:Family', $familyParams + ['city' => 'Viedeň'], $familyFilters + [
			'filter-city' => [['' => '---', 'Graz' => 'Graz', 'Viedeň' => 'Viedeň'], 'Viedeň'],
		]];
		yield 'projects' => ['Admin:Project', $familyParams + ['city' => 'Berlín'], $familyFilters + [
			'filter-city' => [['' => '---', 'Berlín' => 'Berlín'], 'Berlín'],
		]];

		$personParams = ['country' => 3, 'language' => 2, 'gender' => 2, 'driver' => 2, 'smoker' => 1, 'agency' => 2, 'status' => 2];
		$personFilters = [
			'filter-country' => [self::Countries, '3'],
			'filter-language' => [['' => '---', 2 => 'Základná úroveň', 1 => 'Nemčina'], '2'],
			'filter-working-status' => [['' => '---', 1 => 'Aktívny', 2 => 'Neaktívny'], '2'],
			'filter-gender' => [['' => '---', 2 => 'Muž', 1 => 'Žena'], '2'],
			'filter-driver-license' => [self::YesNo, '2'],
			'filter-smoker' => [self::YesNo, '1'],
			'filter-agency' => [self::Agencies, '2'],
			'filter-status' => [['' => '---', 1 => 'Aktívna', 2 => 'Ukončená'], '2'],
		];
		yield 'babysitters' => ['Admin:Babysitter', $personParams, $personFilters];
		yield 'workers' => ['Admin:Worker', $personParams, $personFilters];

		// Countries and agencies of the shown turnuses only; the third turnus is finished.
		yield 'turnuses' => ['Admin:Turnus', ['country' => 3, 'agency' => 2, 'status' => 1], [
			'filter-turnus-country' => [['' => '---', 3 => 'Rakúsko'], '3'],
			'filter-turnus-agency' => [['' => '---', 2 => 'Alfa agentúra'], '2'],
			'filter-turnus-status' => [['' => '---', 1 => 'Aktívny', 2 => 'Ukončený'], '1'],
		]];
		yield 'all turnuses' => ['Admin:Turnus', [], [
			'filter-turnus-country' => [['' => '---', 2 => 'Nemecko', 3 => 'Rakúsko'], ''],
			'filter-turnus-agency' => [['' => '---', 2 => 'Alfa agentúra', 1 => 'Zeta agentúra'], ''],
			'filter-turnus-status' => [['' => '---', 1 => 'Aktívny', 2 => 'Ukončený'], ''],
		]];
	}

	/**
	 * @param array<string, int|string> $params
	 * @param array<string, array{array<int|string, string>, string}> $filters
	 */
	#[DataProvider('lists')]
	public function testFiltersOfferTheWholeCodelistAndKeepTheChosenItem(string $presenter, array $params, array $filters): void
	{
		$this->createFamiliesWithTurnuses();
		// The list reads this one from the address, not from the parameters of the action.
		$this->openAddress('https://opatrovatelky.local/?working-status=2');

		$html = HTMLDocument::createFromString($this->renderPresenter($presenter, $params), LIBXML_NOERROR, 'UTF-8');

		foreach ($filters as $id => [$expected, $selected]) {
			$offered = [];
			$chosen = [];
			foreach ($html->querySelectorAll('select#' . $id . ' option') as $option) {
				$value = (string) $option->getAttribute('value');
				$offered[] = [$value, trim((string) $option->textContent)];
				if ($option->hasAttribute('selected')) {
					$chosen[] = $value;
				}
			}

			self::assertSame(
				array_map(static fn (int|string $value, string $label): array => [(string) $value, $label], array_keys($expected), $expected),
				$offered,
				$id,
			);
			self::assertSame($selected === '' ? [] : [$selected], $chosen, $id);
		}
	}

	private function createFamiliesWithTurnuses(): void
	{
		$austrianFamily = TestDatabase::createFamily([FamilyTableMap::COL_CITY => 'Viedeň', FamilyTableMap::COL_STATE => self::Third]);
		$germanFamily = TestDatabase::createFamily([FamilyTableMap::COL_CITY => 'Graz', FamilyTableMap::COL_STATE => 2]);
		$slovakFamily = TestDatabase::createFamily([FamilyTableMap::COL_CITY => '', FamilyTableMap::COL_STATE => 1]);
		TestDatabase::createFamily([FamilyTableMap::COL_CITY => 'Berlín', FamilyTableMap::COL_TYPE => FamilyType::PROJECT->value]);
		TestDatabase::createBabysitter();
		TestDatabase::createBabysitter(['client_number' => 'W-001', 'type' => PersonType::WORKER->value]);

		TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $austrianFamily, TurnusTableMap::COL_AGENCY_ID => self::Second]);
		TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $germanFamily, TurnusTableMap::COL_AGENCY_ID => 1]);
		TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $slovakFamily, TurnusTableMap::COL_AGENCY_ID => 1, TurnusTableMap::COL_STATUS => 10]);
	}

	private function openAddress(string $url): void
	{
		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(new UrlScript($url)));
	}

	private function addStatus(string $table, string $label): void
	{
		TestDatabase::insert($table, ['id' => self::Second, 'status' => $label, 'color' => '#dc3545']);
	}
}
