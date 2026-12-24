<?php declare(strict_types=1);

namespace Tests\Api;

use App\Model\Enum\Search\SearchType;
use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\PartnerTableMap;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Monolog\LogRecord;
use Nette\Application\BadRequestException;
use Nette\Http\IResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;
use Tests\Support\PHPUnit\SearchSignalTrait;

/**
 * JSON contract for the shared Search component signal (`search-search`).
 * Pins the `{html: ...}` envelope and that type/term drive the rendered fragment.
 */
final class SearchSignalContractTest extends DatabaseTestCase
{
	use PresenterWorkflowTrait;
	use SearchSignalTrait;

	public function testSearchSignalReturnsRenderedRowsForMatchingTerm(): void
	{
		$this->loginAs(UserRole::ADMIN);
		TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Maria',
			FamilyTableMap::COL_SURNAME => 'Hladana',
		]);

		$payload = $this->dispatchSearch(SearchType::FAMILY->value, 'Hladana');

		self::assertArrayHasKey('html', $payload);
		self::assertStringContainsString('Výsledky vyhľadávania - rodiny', $payload['html']);
		self::assertStringContainsString('Hladana', $payload['html']);
	}

	public function testShortTermReturnsEmptyHtmlEnvelope(): void
	{
		$this->loginAs(UserRole::ADMIN);
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Hladana']);

		$payload = $this->dispatchSearch(SearchType::FAMILY->value, 'ab');

		self::assertArrayHasKey('html', $payload);
		self::assertIsString($payload['html']);
		self::assertSame('', trim($payload['html']));
	}

	public function testUnknownTypeSearchesFamilies(): void
	{
		$this->loginAs(UserRole::ADMIN);
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Hladana']);

		foreach ([0, 6, -1] as $type) {
			self::assertStringContainsString('Výsledky vyhľadávania - rodiny', $this->dispatchSearch($type, 'Hladana')['html']);
			self::assertSame(
				[SearchType::FAMILY->value => 1],
				$this->dispatchSearch($type, 'Hladana', signal: 'search-searchMobile')['counts'],
			);
		}
	}

	public function testMobileSearchWithoutTypeReturnsEveryTypeForAdmin(): void
	{
		$this->loginAs(UserRole::ADMIN);
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Hladana']);

		$payload = $this->dispatchSearch(null, 'Hladana', 'Admin:Home', 'search-searchMobile');

		self::assertIsArray($payload['counts']);
		self::assertSame([
			SearchType::BABYSITTER->value,
			SearchType::FAMILY->value,
			SearchType::FAMILY_CONTACT->value,
			SearchType::PARTNER->value,
			SearchType::AGENCY->value,
		], array_keys($payload['counts']));
		self::assertSame(1, $payload['counts'][SearchType::FAMILY->value]);
		self::assertStringContainsString('Hladana', $payload['html']);
	}

	#[DataProvider('provideSearchSignals')]
	public function testGuestOnLoginPageGetsNoSearchResults(string $signal, ?int $type): void
	{
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Hladana']);

		$this->assertSearchForbidden($type, 'Hladana', 'Login:Login', $signal);
	}

	#[DataProvider('provideSearchesDeniedToDealerJunior')]
	public function testRoleWithoutModuleAccessGetsNoSearchResults(string $signal, int $type): void
	{
		// Partners and agencies start at DEALER. DEALER_JUNIOR may open babysitters and families only.
		$this->loginAs(UserRole::DEALER_JUNIOR);
		TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Hladanapartner']);
		TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Hladanaagentura']);

		$this->assertSearchForbidden($type, 'Hladana', 'Admin:Home', $signal);
	}

	/**
	 * @return iterable<string, array{string, int}>
	 */
	public static function provideSearchesDeniedToDealerJunior(): iterable
	{
		yield 'desktop search of partners' => ['search-search', SearchType::PARTNER->value];
		yield 'desktop search of agencies' => ['search-search', SearchType::AGENCY->value];
		yield 'mobile search of partners' => ['search-searchMobile', SearchType::PARTNER->value];
		yield 'mobile search of agencies' => ['search-searchMobile', SearchType::AGENCY->value];
	}

	public function testMobileSearchOfAllTypesSkipsModulesTheRoleMayNotOpen(): void
	{
		$this->loginAs(UserRole::DEALER_JUNIOR);
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Hladana']);
		TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Hladanapartner']);
		TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Hladanaagentura']);

		$payload = $this->dispatchSearch(null, 'Hladana', 'Admin:Home', 'search-searchMobile');

		self::assertIsArray($payload['counts']);
		self::assertSame([
			SearchType::BABYSITTER->value,
			SearchType::FAMILY->value,
			SearchType::FAMILY_CONTACT->value,
		], array_keys($payload['counts']));
		self::assertSame(1, $payload['counts'][SearchType::FAMILY->value]);
		self::assertStringNotContainsString('Hladanapartner', $payload['html']);
		self::assertStringNotContainsString('Hladanaagentura', $payload['html']);
	}

	public function testSearchedNameIsNotWrittenToTheLog(): void
	{
		$this->loginAs(UserRole::ADMIN);
		TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Hladana']);
		$logger = $this->getContainer()->getByType(Logger::class);
		$log = new TestHandler();
		$logger->pushHandler($log);

		try {
			$this->dispatchSearch(SearchType::FAMILY->value, 'Hladana');
			$this->dispatchSearch(null, 'Hladana', 'Admin:Home', 'search-searchMobile');
		} finally {
			$logger->popHandler();
		}

		$contexts = array_map(static fn (LogRecord $record): array => $record->context, $log->getRecords());
		self::assertSame([
			['type' => SearchType::FAMILY->value, 'termLength' => 7, 'results' => 1],
			['type' => 'all', 'termLength' => 7, 'results' => 1],
		], $contexts);
		foreach ($log->getRecords() as $record) {
			self::assertStringNotContainsString('Hladana', (string) json_encode($record->toArray()));
		}
	}

	public function testDealerMaySearchPartnersAndAgencies(): void
	{
		$this->loginAs(UserRole::DEALER);
		TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Hladanapartner']);
		TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Hladanaagentura']);

		$payload = $this->dispatchSearch(null, 'Hladana', 'Admin:Home', 'search-searchMobile');

		self::assertSame(1, $payload['counts'][SearchType::PARTNER->value]);
		self::assertSame(1, $payload['counts'][SearchType::AGENCY->value]);
		self::assertStringContainsString('Hladanapartner', $payload['html']);
		self::assertStringContainsString('Hladanaagentura', $payload['html']);
	}

	/**
	 * @return iterable<string, array{string, ?int}>
	 */
	public static function provideSearchSignals(): iterable
	{
		yield 'desktop search' => ['search-search', SearchType::FAMILY->value];
		yield 'mobile search of one type' => ['search-searchMobile', SearchType::FAMILY->value];
		yield 'mobile search of all types' => ['search-searchMobile', null];
	}

	private function assertSearchForbidden(?int $type, string $term, string $presenterName, string $signal): void
	{
		try {
			$this->dispatchSearch($type, $term, $presenterName, $signal);
		} catch (BadRequestException $exception) {
			self::assertSame(IResponse::S403_Forbidden, $exception->getHttpCode());

			return;
		}

		self::fail('Search signal ' . $signal . ' on ' . $presenterName . ' must be rejected.');
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->removeSearchRequest();

		parent::tearDown();
	}
}
