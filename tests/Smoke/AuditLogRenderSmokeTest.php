<?php declare(strict_types=1);

namespace Tests\Smoke;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\BabysitterDiseaseTableMap;
use App\Model\Table\BabysitterPositionPreferenceTableMap;
use App\Model\Table\BabysitterQualificationTableMap;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\FileTableMap;
use App\Model\Table\MissingRegistryTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\SecurityAuditLogTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\TranslateTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Dom\Element;
use Nette\Application\BadRequestException;
use Nette\Http\Request as HttpRequest;
use Nette\Http\UrlScript;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\HtmlReader;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * Renders the change log and the login log with real rows.
 * PHPStan does not check names used in Latte, so a renamed property shows up only here.
 */
final class AuditLogRenderSmokeTest extends DatabaseTestCase
{
	use HtmlReader;
	use PresenterWorkflowTrait;

	private const int Missing = 9999;

	protected function setUp(): void
	{
		parent::setUp();

		$this->loginAs(UserRole::CEO);
		$this->openAddress('');
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');

		parent::tearDown();
	}

	public function testChangeLogNamesEveryRecordAndLinksToIt(): void
	{
		$babysitterId = $this->createBabysitter();
		$familyId = $this->createFamily();
		$partnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner & spol.']);
		$agencyId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Agentúra Sever']);
		$countryId = TestDatabase::createCountry([CountryTableMap::COL_NAME => 'Nemecko']);
		$userId = TestDatabase::createUser([UserTableMap::COL_NAME => 'Jana', UserTableMap::COL_SECOND_NAME => 'Spravna']);
		$turnusId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_DATE_TO => null,
		]);
		$emptyTurnusId = TestDatabase::createTurnus([TurnusTableMap::COL_DATE_FROM => null, TurnusTableMap::COL_DATE_TO => null]);
		$proposalId = $this->createProposal($familyId, $babysitterId);
		$todoId = $this->createTodo('Zavolať', $familyId, $babysitterId);
		$bareTodoId = $this->createTodo('', 0, 0);
		$missingId = TestDatabase::insert(MissingRegistryTableMap::TABLE_NAME, [
			MissingRegistryTableMap::COL_USER_ID => $userId,
			MissingRegistryTableMap::COL_DATE_FROM => '2026-06-01',
			MissingRegistryTableMap::COL_DATE_TO => '2026-06-05',
		]);
		$translationId = TestDatabase::insert(TranslateTableMap::TABLE_NAME, [
			TranslateTableMap::COL_SLOVAK => 'Áno',
			TranslateTableMap::COL_GERMAN => 'Ja',
		]);
		$unnamedId = TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_NAME => '',
			OpatrovatelkaTableMap::COL_SURNAME => '',
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => '',
		]);

		$babysitter = 'Nová Eva (B-1)';
		$family = 'Rodinová Mária (F-1)';
		$turnus = "Turnus #$turnusId: $family / $babysitter (01.06.2026 - ?)";
		$expected = [
			$this->logChange('babysitter.address', OpatrovatelkaTableMap::TABLE_NAME, $babysitterId, 'Opatrovateľky / pracovníci', 'Základné informácie', $babysitter, "/babysitter/update/$babysitterId"),
			$this->logChange('babysitter.video', OpatrovatelkaTableMap::TABLE_NAME, $unnamedId, 'Opatrovateľky / pracovníci', 'Video profilu', "Profil #$unnamedId", "/babysitter/update/$unnamedId"),
			$this->logChange('family.info', FamilyTableMap::TABLE_NAME, $familyId, 'Rodiny', 'Základné informácie', $family, "/family/update/$familyId"),
			$this->logChange('turnus.update', TurnusTableMap::TABLE_NAME, $turnusId, 'Evidencia / turnusy', 'Turnus', $turnus, "/turnus/update/$turnusId"),
			$this->logChange('turnus.statusA1', TurnusTableMap::TABLE_NAME, $emptyTurnusId, 'Evidencia / turnusy', 'Status A1', "Turnus #$emptyTurnusId: Rodina neuvedená / Opatrovateľka neuvedená", "/turnus/update/$emptyTurnusId"),
			$this->logChange('proposal.update', FamilyProposalTableMap::TABLE_NAME, $proposalId, 'Návrhy', 'Návrh', "Návrh #$proposalId: $family / $babysitter", "/proposal/update/$proposalId"),
			$this->logChange('todo.update', TodoClientTableMap::TABLE_NAME, $todoId, 'Todo', 'Úloha', "Zavolať: $family / $babysitter", "/todo/update/$todoId"),
			$this->logChange('todo.update', TodoClientTableMap::TABLE_NAME, $bareTodoId, 'Todo', 'Úloha', "Úloha #$bareTodoId", "/todo/update/$bareTodoId"),
			$this->logChange('missingRegistry.row', MissingRegistryTableMap::TABLE_NAME, $missingId, 'Neprítomnosti', 'Neprítomnosť', "Neprítomnosť #$missingId: Spravna Jana (01.06.2026 - 05.06.2026)", null),
			$this->logChange('partner.update', PartnerTableMap::TABLE_NAME, $partnerId, 'Partneri', 'Partner', 'Partner & spol.', "/partner/update/$partnerId"),
			$this->logChange('agency.update', AgencyTableMap::TABLE_NAME, $agencyId, 'Agentúry', 'Agentúra', 'Agentúra Sever', "/agency/update/$agencyId"),
			$this->logChange('user.access', UserTableMap::TABLE_NAME, $userId, 'Používatelia', 'Prístup používateľa', 'Spravna Jana', "/user-management/update/$userId"),
			$this->logChange('country.update', CountryTableMap::TABLE_NAME, $countryId, 'Nastavenia', 'Krajina', 'Nemecko', "/country/update/$countryId"),
			$this->logChange('translation.update', TranslateTableMap::TABLE_NAME, $translationId, 'Nastavenia', 'Preklad', "Preklad #$translationId", null),
			$this->logChange('unknown.form', 'sn_unknown', 7, 'unknown.form', 'unknown.form', '#7', null),
			// A document stands for its owner, the file is only a note.
			$this->logDocument('documents.babysitter', "babysitters/$babysitterId", 'Opatrovateľky / pracovníci', $babysitter, "/babysitter/update/$babysitterId"),
			$this->logDocument('documents.family', "families-orders/$familyId", 'Rodiny', $family, "/family/update/$familyId"),
			$this->logDocument('documents.family', "families-contracts/$familyId", 'Rodiny', $family, "/family/update/$familyId"),
			$this->logDocument('documents.partner', "partners/$partnerId", 'Partneri', 'Partner & spol.', "/partner/update/$partnerId"),
			$this->logDocument('documents.agency', "agencies/$agencyId", 'Agentúry', 'Agentúra Sever', "/agency/update/$agencyId"),
			$this->logDocument('documents.turnus', "turnus/$turnusId", 'Evidencia / turnusy', $turnus, "/turnus/update/$turnusId"),
			$this->logDocument('documents.babysitter', 'elsewhere/x', 'Opatrovateľky / pracovníci', 'zmluva.pdf', null),
			$this->logChange('documents.family', FileTableMap::TABLE_NAME, self::Missing, 'Rodiny', 'Dokumenty', '#' . self::Missing, null),
		];

		self::assertSame(array_reverse($expected), array_map(
			fn (Element $row): array => $this->readEntity($row),
			$this->readRows($this->renderDocument('Admin:ChangeLog')),
		));
	}

	/** The lists are stored in tables of their own, the ID in the log is the ID of the babysitter. */
	public function testChangeInAListOfTheBabysitterCarriesHerName(): void
	{
		$babysitterId = $this->createBabysitter();
		$expected = [];
		foreach ([
			[BabysitterDiseaseTableMap::TABLE_NAME, 'babysitter.profile', 'Profil'],
			[BabysitterQualificationTableMap::TABLE_NAME, 'babysitter.workProfile', 'Odborné zameranie'],
			[BabysitterPositionPreferenceTableMap::TABLE_NAME, 'babysitter.workProfile', 'Odborné zameranie'],
		] as [$table, $context, $contextLabel]) {
			$expected[] = $this->logChange($context, $table, $babysitterId, 'Opatrovateľky / pracovníci', $contextLabel, 'Nová Eva (B-1)', "/babysitter/update/$babysitterId");
		}
		$this->logChange('babysitter.main', OpatrovatelkaTableMap::TABLE_NAME, TestDatabase::createBabysitter(), '', '', '', null);

		foreach (['Nová', 'eva nova', 'B-1'] as $name) {
			$this->openAddress('entity=' . rawurlencode($name));
			self::assertSame(array_reverse($expected), array_map(
				fn (Element $row): array => $this->readEntity($row),
				$this->readRows($this->renderDocument('Admin:ChangeLog')),
			), $name);
		}
	}

	/** The detail of such a record ends with an error, so its name stays readable but leads nowhere. */
	public function testRecordThatCannotBeOpenedHasNoLink(): void
	{
		$familyId = $this->createFamily([FamilyTableMap::COL_DELETED => 1]);
		$livingFamilyId = $this->createFamily([FamilyTableMap::COL_CLIENT_NUMBER => 'F-2']);
		$babysitterId = $this->createBabysitter([OpatrovatelkaTableMap::COL_ACTIVE => 0]);
		$turnusId = TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $livingFamilyId, TurnusTableMap::COL_DELETED => 1]);
		$livingTurnusId = TestDatabase::createTurnus([TurnusTableMap::COL_FAMILY_ID => $familyId]);
		$proposalId = $this->createProposal($livingFamilyId, 0, [FamilyProposalTableMap::COL_DELETED => 1]);

		$family = 'Rodinová Mária (F-1)';
		$livingFamily = 'Rodinová Mária (F-2)';
		$period = '(01.06.2026 - 30.06.2026)';
		$expected = [
			$this->logChange('family.info', FamilyTableMap::TABLE_NAME, $familyId, 'Rodiny', 'Základné informácie', $family, null),
			$this->logDocument('documents.family', "families-orders/$familyId", 'Rodiny', $family, null),
			$this->logChange('babysitter.main', OpatrovatelkaTableMap::TABLE_NAME, $babysitterId, 'Opatrovateľky / pracovníci', 'Úvod', 'Nová Eva (B-1)', null),
			$this->logChange('turnus.update', TurnusTableMap::TABLE_NAME, $turnusId, 'Evidencia / turnusy', 'Turnus', "Turnus #$turnusId: $livingFamily / Opatrovateľka neuvedená $period", null),
			$this->logChange('proposal.update', FamilyProposalTableMap::TABLE_NAME, $proposalId, 'Návrhy', 'Návrh', "Návrh #$proposalId: $livingFamily / Opatrovateľka neuvedená", null),
			// The turnus of a deleted family opens.
			$this->logChange('turnus.update', TurnusTableMap::TABLE_NAME, $livingTurnusId, 'Evidencia / turnusy', 'Turnus', "Turnus #$livingTurnusId: $family / Opatrovateľka neuvedená $period", "/turnus/update/$livingTurnusId"),
		];
		foreach ([
			['partner.update', PartnerTableMap::TABLE_NAME, 'Partneri', 'Partner'],
			['agency.update', AgencyTableMap::TABLE_NAME, 'Agentúry', 'Agentúra'],
			['user.access', UserTableMap::TABLE_NAME, 'Používatelia', 'Prístup používateľa'],
			['country.update', CountryTableMap::TABLE_NAME, 'Nastavenia', 'Krajina'],
			['translation.update', TranslateTableMap::TABLE_NAME, 'Nastavenia', 'Preklad'],
			['todo.update', TodoClientTableMap::TABLE_NAME, 'Todo', 'Úloha'],
			['babysitter.main', OpatrovatelkaTableMap::TABLE_NAME, 'Opatrovateľky / pracovníci', 'Úvod'],
		] as [$context, $table, $section, $contextLabel]) {
			$expected[] = $this->logChange($context, $table, self::Missing, $section, $contextLabel, '#' . self::Missing, null);
		}

		self::assertSame(array_reverse($expected), array_map(
			fn (Element $row): array => $this->readEntity($row),
			$this->readRows($this->renderDocument('Admin:ChangeLog')),
		));
	}

	public function testChangeLogShowsValuesStatusAndAuthor(): void
	{
		$named = TestDatabase::createUser([UserTableMap::COL_NAME => 'Jana', UserTableMap::COL_SECOND_NAME => 'Spravna']);
		$onlyEmail = TestDatabase::createUser([UserTableMap::COL_NAME => '', UserTableMap::COL_SECOND_NAME => '', UserTableMap::COL_EMAIL => 'iba.email@example.test']);
		$onlyAcronym = TestDatabase::createUser([
			UserTableMap::COL_NAME => '',
			UserTableMap::COL_SECOND_NAME => '',
			UserTableMap::COL_EMAIL => '',
			UserTableMap::COL_ACRONYM => 'XY',
		]);

		$created = ['Vytvorené', 'badge bg-success'];
		$updated = ['Upravené', 'badge bg-warning text-dark'];
		$deleted = ['Vymazané', 'badge bg-danger'];
		$expected = [];
		// user, value type, old ID, old label, new ID, new label, action in metadata → who, old, new, status, type
		foreach ([
			[$named, 'text', null, 'stará <b>', null, 'nová & iná', null, 'Jana Spravna', 'stará <b>', 'nová & iná', $updated, 'Text'],
			[$onlyEmail, 'select', '1', '', '2', null, null, 'iba.email@example.test', '1', '2', $updated, 'Výber'],
			[$onlyAcronym, 'bool', null, null, '1', 'Áno', null, 'XY', '-', 'Áno', $created, 'Áno/Nie'],
			[null, 'date', null, '01.06.2026', null, '', null, 'Bez používateľa', '01.06.2026', '-', $deleted, 'Dátum'],
			[self::Missing, 'float', null, null, null, null, null, 'Bez používateľa', '-', '-', $updated, 'Číslo'],
			[$named, 'int', null, 'a', null, 'b', 'created', 'Jana Spravna', 'a', 'b', $created, 'Číslo'],
			[$named, 'file', null, 'a', null, 'b', 'uploaded', 'Jana Spravna', 'a', 'b', $created, 'Súbor'],
			[$named, 'junction', null, 'a', null, 'b', 'added', 'Jana Spravna', 'a', 'b', $created, 'Zoznam'],
			[$named, 'junction', null, 'a', null, 'b', 'removed', 'Jana Spravna', 'a', 'b', $deleted, 'Zoznam'],
			[$named, 'other', null, 'a', null, 'b', 'deleted', 'Jana Spravna', 'a', 'b', $deleted, 'other'],
			[$named, 'text', null, null, null, 'b', 'updated', 'Jana Spravna', '-', 'b', $updated, 'Text'],
		] as $index => [$userId, $valueType, $oldId, $old, $newId, $new, $action, $who, $oldText, $newText, $status, $typeLabel]) {
			TestDatabase::createChangeLog([
				ChangeLogTableMap::COL_FIELD_LABEL => 'Pole ' . $index,
				ChangeLogTableMap::COL_USER_ID => $userId,
				ChangeLogTableMap::COL_VALUE_TYPE => $valueType,
				ChangeLogTableMap::COL_OLD_VALUE_ID => $oldId,
				ChangeLogTableMap::COL_OLD_VALUE_LABEL => $old,
				ChangeLogTableMap::COL_NEW_VALUE_ID => $newId,
				ChangeLogTableMap::COL_NEW_VALUE_LABEL => $new,
				ChangeLogTableMap::COL_METADATA => $action === null ? null : '{"action":"' . $action . '"}',
				ChangeLogTableMap::COL_CREATED_AT => sprintf('2026-06-05 14:00:%02d', $index),
			]);
			$expected[] = [sprintf('05.06.2026 14:00:%02d', $index), $who, 'Pole ' . $index . ' Úvod', $oldText, $newText, ...$status, $typeLabel];
		}

		self::assertSame(array_reverse($expected), array_map(
			function (Element $row): array {
				$cells = array_map($this->text(...), $this->findAll($row, 'td'));

				return [$cells[0], $cells[1], $cells[3], $cells[4], $cells[5], $cells[6], (string) $row->querySelector('.badge')?->getAttribute('class'), $cells[7]];
			},
			$this->readRows($this->renderDocument('Admin:ChangeLog')),
		));
	}

	public function testChangeLogFormKeepsTheFilterOnEveryPage(): void
	{
		$userId = TestDatabase::createUser([UserTableMap::COL_NAME => 'Jana', UserTableMap::COL_SECOND_NAME => 'Spravna']);
		$familyId = $this->createFamily();
		$this->insertRows(ChangeLogTableMap::TABLE_NAME, 51, static fn (int $number): array => [
			ChangeLogTableMap::COL_CONTEXT => 'family.info',
			ChangeLogTableMap::COL_ENTITY_TABLE => FamilyTableMap::TABLE_NAME,
			ChangeLogTableMap::COL_ENTITY_ID => $familyId,
			ChangeLogTableMap::COL_FIELD_NAME => 'city',
			ChangeLogTableMap::COL_FIELD_LABEL => 'Mesto ' . $number,
			ChangeLogTableMap::COL_OLD_VALUE_LABEL => 'Graz',
			ChangeLogTableMap::COL_NEW_VALUE_LABEL => 'Wien',
			ChangeLogTableMap::COL_USER_ID => $userId,
			ChangeLogTableMap::COL_CREATED_AT => '2026-06-05 14:00:00',
		]);
		TestDatabase::createChangeLog([ChangeLogTableMap::COL_FIELD_LABEL => 'Iné']);

		$filters = ['user' => (string) $userId, 'dateFrom' => '2026-06-05', 'dateTo' => '2026-06-05', 'section' => 'family', 'status' => 'updated', 'entity' => 'Rodinová', 'q' => 'Wien'];
		$this->openAddress(http_build_query($filters));
		$document = $this->renderDocument('Admin:ChangeLog');

		$rows = $this->readRows($document);
		self::assertCount(50, $rows);
		self::assertStringStartsWith('Mesto 51 ', $this->text($this->findAll($rows[0], 'td')[3]));
		self::assertSame($filters, $this->readForm($document, '.change-log-filter'));
		self::assertSame(['Všetci', 'Jana Spravna'], $this->readOptions($document, '#change-log-user'));
		self::assertSame([
			'Všetky', 'Opatrovateľky / pracovníci', 'Rodiny', 'Evidencia / turnusy', 'Návrhy', 'Todo', 'Neprítomnosti', 'Partneri', 'Agentúry', 'Používatelia', 'Nastavenia',
		], $this->readOptions($document, '#change-log-section'));
		self::assertSame(['Všetky', 'Vytvorené', 'Upravené', 'Vymazané'], $this->readOptions($document, '#change-log-action'));
		self::assertSame($filters + ['page' => '2'], $this->readPageLink($document, 'Stránka 2'));

		foreach ([2, 99] as $page) {
			$lastPage = $this->renderDocument('Admin:ChangeLog', ['page' => $page]);
			self::assertCount(1, $this->readRows($lastPage), "Page $page");
			self::assertSame('2', $this->text($lastPage->querySelector('.page-item.active')));
		}

		$this->openAddress('q=' . rawurlencode('nič také'));
		$empty = $this->renderDocument('Admin:ChangeLog');
		self::assertSame(['Zatiaľ nie sú evidované žiadne zmeny.'], array_map($this->text(...), $this->readRows($empty)));
		self::assertNull($empty->querySelector('.pagination'));

		$this->openAddress('user=x&section=x&status=x&dateFrom=x&dateTo=31.2.2026');
		self::assertCount(50, $this->readRows($this->renderDocument('Admin:ChangeLog')), 'A value outside the offer filters nothing.');
	}

	public function testLoginLogShowsEveryResultAndItsAuthor(): void
	{
		$userId = TestDatabase::createUser([UserTableMap::COL_NAME => 'Jana', UserTableMap::COL_SECOND_NAME => 'Spravna']);
		$expected = [];
		foreach ([
			['login_success', $userId, 'jana@example.test', '10.0.0.1', 'Chrome <b>', 'Úspešné', 'badge bg-success', 'Jana Spravna'],
			['login_failed', null, 'cudzi@example.test', '10.0.0.2', 'Firefox', 'Neúspešné', 'badge bg-danger', 'cudzi@example.test'],
			['login_blocked', null, null, null, null, 'Blokované', 'badge bg-warning text-dark', 'Bez používateľa'],
			['login_limit_unavailable', null, 'x@example.test', '10.0.0.4', 'Edge', 'Limit nedostupný', 'badge bg-dark', 'x@example.test'],
		] as $index => [$event, $user, $email, $ip, $agent, $label, $class, $who]) {
			$this->insertLogin($event, $user, $email, $ip, $agent, sprintf('2026-06-05 14:00:%02d', $index));
			$expected[] = [sprintf('05.06.2026 14:00:%02d', $index), $label, $class, $who, $email ?? '-', $ip ?? '-', $agent ?? '-'];
		}
		$this->insertLogin('logout', $userId, 'jana@example.test', '10.0.0.1', 'Chrome', '2026-06-05 15:00:00');

		self::assertSame(array_reverse($expected), array_map(
			function (Element $row): array {
				$cells = array_map($this->text(...), $this->findAll($row, 'td'));

				return [$cells[0], $cells[1], (string) $row->querySelector('.badge')?->getAttribute('class'), ...array_slice($cells, 2)];
			},
			$this->readRows($this->renderDocument('Admin:LoginLog')),
		));
	}

	public function testLoginLogFormKeepsTheFilterOnEveryPage(): void
	{
		$userId = TestDatabase::createUser([UserTableMap::COL_NAME => 'Jana', UserTableMap::COL_SECOND_NAME => 'Spravna']);
		$this->insertRows(SecurityAuditLogTableMap::TABLE_NAME, 51, static fn (int $number): array => [
			SecurityAuditLogTableMap::COL_EVENT_TYPE => 'login_success',
			SecurityAuditLogTableMap::COL_USER_ID => $userId,
			SecurityAuditLogTableMap::COL_EMAIL => 'jana@example.test',
			SecurityAuditLogTableMap::COL_IP_ADDRESS => '10.0.0.' . $number,
			SecurityAuditLogTableMap::COL_USER_AGENT => 'Chrome',
			SecurityAuditLogTableMap::COL_CREATED_AT => '2026-06-05 14:00:00',
		]);
		$this->insertLogin('login_failed', null, 'cudzi@example.test', '192.168.0.1', 'Firefox', '2026-06-06 14:00:00');

		$filters = ['event' => 'login_success', 'user' => (string) $userId, 'dateFrom' => '2026-06-05', 'dateTo' => '2026-06-05', 'ip' => '10.0', 'q' => 'Chrome'];
		$this->openAddress(http_build_query($filters));
		$document = $this->renderDocument('Admin:LoginLog');

		$rows = $this->readRows($document);
		self::assertCount(50, $rows);
		self::assertSame('10.0.0.51', $this->text($this->findAll($rows[0], 'td')[4]));
		self::assertSame($filters, $this->readForm($document, '.login-log-filter'));
		self::assertSame(['Všetky', 'Úspešné', 'Neúspešné', 'Blokované', 'Limit nedostupný'], $this->readOptions($document, '#login-log-event'));
		self::assertSame(['Všetci', 'Jana Spravna'], $this->readOptions($document, '#login-log-user'));
		self::assertSame($filters + ['page' => '2'], $this->readPageLink($document, 'Stránka 2'));

		foreach ([2, 99] as $page) {
			$lastPage = $this->renderDocument('Admin:LoginLog', ['page' => $page]);
			self::assertCount(1, $this->readRows($lastPage), "Page $page");
			self::assertSame('2', $this->text($lastPage->querySelector('.page-item.active')));
		}

		$this->openAddress('event=logout&user=x&dateFrom=x');
		self::assertCount(50, $this->readRows($this->renderDocument('Admin:LoginLog')), 'A value outside the offer filters nothing.');

		$this->openAddress('q=' . rawurlencode('nič také'));
		self::assertSame(
			['Zatiaľ nie sú evidované žiadne prihlásenia.'],
			array_map($this->text(...), $this->readRows($this->renderDocument('Admin:LoginLog'))),
		);
	}

	/** An address written by hand may send a list instead of a text. */
	public function testListInTheAddressFiltersNothing(): void
	{
		TestDatabase::createChangeLog();
		$this->insertLogin('login_success', null, 'jana@example.test', '10.0.0.1', 'Chrome', '2026-06-05 14:00:00');
		$this->openAddress('user[]=1&dateFrom[]=x&dateTo[]=x&section[]=x&status[]=x&entity[]=x&q[]=x&event[]=x&ip[]=x');

		foreach (['ChangeLog', 'LoginLog'] as $presenter) {
			$rows = $this->readRows($this->renderDocument('Admin:' . $presenter));
			self::assertCount(1, $rows);
			self::assertNotNull($rows[0]->querySelector('.badge'), $presenter);
		}
	}

	public function testOtherRolesCannotOpenTheLogs(): void
	{
		foreach ([UserRole::DEALER, UserRole::DEALER_JUNIOR] as $role) {
			$this->loginAs($role);
			foreach (['ChangeLog', 'LoginLog'] as $presenter) {
				try {
					$this->runPresenter('Admin:' . $presenter);
					self::fail("$role->value must not open $presenter.");
				} catch (BadRequestException $exception) {
					self::assertSame(403, $exception->getCode());
				}
			}
		}
	}

	/**
	 * @return array{string, string, ?string, string, string} what the row of the change has to show, see readEntity()
	 */
	private function logChange(string $context, string $table, int $entityId, string $section, string $contextLabel, string $label, ?string $link, string $note = ''): array
	{
		TestDatabase::createChangeLog([
			ChangeLogTableMap::COL_CONTEXT => $context,
			ChangeLogTableMap::COL_ENTITY_TABLE => $table,
			ChangeLogTableMap::COL_ENTITY_ID => $entityId,
		]);

		return [$section, $label, $link, $note, 'Poznámka ' . $contextLabel];
	}

	/**
	 * @return array{string, string, ?string, string, string}
	 */
	private function logDocument(string $context, string $dir, string $section, string $label, ?string $link): array
	{
		$fileId = TestDatabase::createFile([FileTableMap::COL_DIR => $dir, FileTableMap::COL_NAME => 'zmluva.pdf']);

		return $this->logChange($context, FileTableMap::TABLE_NAME, $fileId, $section, 'Dokumenty', $label, $link, 'Súbor: zmluva.pdf');
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createBabysitter(array $overrides = []): int
	{
		return TestDatabase::createBabysitter($overrides + [
			OpatrovatelkaTableMap::COL_NAME => 'Eva',
			OpatrovatelkaTableMap::COL_SURNAME => 'Nová',
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-1',
		]);
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createFamily(array $overrides = []): int
	{
		return TestDatabase::createFamily($overrides + [
			FamilyTableMap::COL_NAME => 'Mária',
			FamilyTableMap::COL_SURNAME => 'Rodinová',
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-1',
		]);
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createProposal(int $familyId, int $babysitterId, array $overrides = []): int
	{
		return TestDatabase::insert(FamilyProposalTableMap::TABLE_NAME, $overrides + [
			FamilyProposalTableMap::COL_FAMILY_ID => $familyId,
			FamilyProposalTableMap::COL_BABYSITTER_ID => $babysitterId,
			FamilyProposalTableMap::COL_DELETED => 0,
		]);
	}

	private function createTodo(string $title, int $familyId, int $babysitterId): int
	{
		return TestDatabase::insert(TodoClientTableMap::TABLE_NAME, [
			TodoClientTableMap::COL_TITLE => $title,
			TodoClientTableMap::COL_FAMILY_ID => $familyId,
			TodoClientTableMap::COL_BABYSITTER_ID => $babysitterId,
		]);
	}

	private function insertLogin(string $event, ?int $userId, ?string $email, ?string $ip, ?string $agent, string $createdAt): void
	{
		TestDatabase::insert(SecurityAuditLogTableMap::TABLE_NAME, [
			SecurityAuditLogTableMap::COL_EVENT_TYPE => $event,
			SecurityAuditLogTableMap::COL_USER_ID => $userId,
			SecurityAuditLogTableMap::COL_EMAIL => $email,
			SecurityAuditLogTableMap::COL_IP_ADDRESS => $ip,
			SecurityAuditLogTableMap::COL_USER_AGENT => $agent,
			SecurityAuditLogTableMap::COL_CREATED_AT => $createdAt,
		]);
	}

	/**
	 * @param callable(int): array<string, mixed> $createRow
	 */
	private function insertRows(string $table, int $count, callable $createRow): void
	{
		$this->getDatabase()->table($table)->insert(array_map($createRow, range(1, $count)));
	}

	private function openAddress(string $query): void
	{
		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(new UrlScript('https://opatrovatelky.local/?' . $query)));
	}

	/**
	 * @return list<Element>
	 */
	private function readRows(Element $document): array
	{
		// The side panels of the layout have tables of their own.
		return array_values(array_filter(
			$this->findAll($document, '.table-responsive tbody tr'),
			static fn (Element $row): bool => $row->closest('.offcanvas') === null,
		));
	}

	/**
	 * @return array{string, string, ?string, string, string} section, record, its link, note, field with its form
	 */
	private function readEntity(Element $row): array
	{
		[, , $entity, $field] = $this->findAll($row, 'td');
		$muted = $this->findAll($entity, 'div.text-muted');
		$link = $entity->querySelector('a');

		return [
			$this->text($muted[0]),
			$this->text($link ?? $entity->querySelector('span')),
			$link?->getAttribute('href'),
			$this->text($muted[1] ?? null),
			$this->text($field),
		];
	}

	/**
	 * @return array<string, string> name of the field => its value
	 */
	private function readForm(Element $document, string $selector): array
	{
		$values = [];
		foreach ($this->findAll($document, $selector . ' [name]') as $field) {
			$source = $field->localName === 'select' ? $field->querySelector('option[selected]') : $field;
			$values[(string) $field->getAttribute('name')] = (string) $source?->getAttribute('value');
		}

		return $values;
	}

	/**
	 * @return list<string>
	 */
	private function readOptions(Element $document, string $selector): array
	{
		return array_map($this->text(...), $this->findAll($document, $selector . ' option'));
	}

	/**
	 * @return array<mixed>
	 */
	private function readPageLink(Element $document, string $label): array
	{
		$href = (string) $document->querySelector('.pagination a[aria-label="' . $label . '"]')?->getAttribute('href');
		parse_str((string) parse_url($href, PHP_URL_QUERY), $query);

		return $query;
	}
}
