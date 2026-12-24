<?php declare(strict_types=1);

namespace Tests\Regression;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Nette\Application\BadRequestException;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;
use Nette\Database\Table\ActiveRow;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\ConfirmedFormWorkflowTrait;

final class AdminCreateSignalRegressionTest extends DatabaseTestCase
{
	use ConfirmedFormWorkflowTrait;

	/**
	 * @return iterable<string, array{array<string, mixed>}>
	 */
	public static function createFlows(): iterable
	{
		yield 'family' => [[
			'presenter' => 'Admin:Family',
			'button' => 'Pridať novú rodinu',
			'confirm' => 'Naozaj chcete vytvoriť novú rodinu?',
			'legacySignal' => 'create',
			'table' => FamilyTableMap::TABLE_NAME,
			'auditContext' => 'family.shortInfo',
			'auditTable' => FamilyTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created', 'created_as' => 'family'],
			'assertion' => 'family',
		]];
		yield 'babysitter' => [[
			'presenter' => 'Admin:Babysitter',
			'button' => 'Pridať novú opatrovateľku',
			'confirm' => 'Naozaj chcete vytvoriť novú opatrovateľku?',
			'legacySignal' => 'create',
			'table' => OpatrovatelkaTableMap::TABLE_NAME,
			'auditContext' => 'babysitter.main',
			'auditTable' => OpatrovatelkaTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created', 'created_as' => 'babysitter'],
			'assertion' => 'babysitter',
		]];
		yield 'partner' => [[
			'presenter' => 'Admin:Partner',
			'button' => 'Pridať nového partnera',
			'confirm' => 'Naozaj chcete vytvoriť nového partnera?',
			'legacySignal' => 'create',
			'table' => PartnerTableMap::TABLE_NAME,
			'auditContext' => 'partner.update',
			'auditTable' => PartnerTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created'],
			'assertion' => 'partner',
		]];
		yield 'agency' => [[
			'presenter' => 'Admin:Agency',
			'button' => 'Pridať novú agentúru',
			'confirm' => 'Naozaj chcete vytvoriť novú agentúru?',
			'legacySignal' => 'create',
			'table' => AgencyTableMap::TABLE_NAME,
			'auditContext' => 'agency.update',
			'auditTable' => AgencyTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created'],
			'assertion' => 'agency',
		]];
		yield 'worker' => [[
			'presenter' => 'Admin:Worker',
			'button' => 'Pridať nového pracovníka',
			'confirm' => 'Naozaj chcete vytvoriť nového pracovníka?',
			'legacySignal' => 'create',
			'table' => OpatrovatelkaTableMap::TABLE_NAME,
			'auditContext' => 'babysitter.main',
			'auditTable' => OpatrovatelkaTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created', 'created_as' => 'worker'],
			'assertion' => 'worker',
		]];
		yield 'project' => [[
			'presenter' => 'Admin:Project',
			'button' => 'Pridať nový projekt',
			'confirm' => 'Naozaj chcete vytvoriť nový projekt?',
			'legacySignal' => 'create',
			'table' => FamilyTableMap::TABLE_NAME,
			'auditContext' => 'family.shortInfo',
			'auditTable' => FamilyTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created', 'created_as' => 'project'],
			'assertion' => 'project',
		]];
		yield 'turnus' => [[
			'presenter' => 'Admin:Turnus',
			'button' => 'Pridať nový turnus',
			'confirm' => 'Naozaj chcete vytvoriť nový turnus?',
			'legacySignal' => 'create',
			'table' => TurnusTableMap::TABLE_NAME,
			'auditContext' => 'turnus.update',
			'auditTable' => TurnusTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created'],
			'assertion' => 'turnus',
		]];
		yield 'todo' => [[
			'presenter' => 'Admin:Todo',
			'button' => 'Vytvoriť novú úlohu',
			'confirm' => 'Naozaj chcete vytvoriť novú úlohu?',
			'legacySignal' => 'create',
			'table' => TodoClientTableMap::TABLE_NAME,
			'auditContext' => 'todo.update',
			'auditTable' => TodoClientTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created'],
			'assertion' => 'todo',
		]];
		yield 'country' => [[
			'presenter' => 'Admin:Country',
			'button' => 'Pridať novú krajinu',
			'confirm' => 'Naozaj chcete vytvoriť novú krajinu?',
			'legacySignal' => 'create',
			'table' => CountryTableMap::TABLE_NAME,
			'auditContext' => 'country.update',
			'auditTable' => CountryTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created'],
			'assertion' => 'country',
		]];
		yield 'user-management' => [[
			'presenter' => 'Admin:UserManagement',
			'button' => 'Pridať nového užívateľa',
			'confirm' => 'Naozaj chcete vytvoriť nového užívateľa?',
			'legacySignal' => 'create',
			'table' => UserTableMap::TABLE_NAME,
			'auditContext' => 'user.profile',
			'auditTable' => UserTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created'],
			'assertion' => 'user-management',
		]];
	}

	/**
	 * @param array<string, mixed> $flow
	 */
	#[DataProvider('createFlows')]
	public function testCreateRequiresConfirmedPostAndLegacyGetDoesNotCreate(array $flow): void
	{
		$adminId = $this->loginAs(UserRole::ADMIN);
		$html = $this->renderFlow($flow);

		self::assertStringContainsString((string) $flow['button'], $html);
		self::assertStringContainsString((string) $flow['confirm'], $html);
		self::assertStringNotContainsString((string) ($flow['legacyCreateNeedle'] ?? 'do=create'), $html);

		$table = (string) $flow['table'];
		$entityCountBefore = $this->rowCount($table);
		$changeLogCountBefore = $this->rowCount(ChangeLogTableMap::TABLE_NAME);

		$response = $this->runFormRequest((string) $flow['presenter'], 'GET', [
			'action' => $flow['action'] ?? 'default',
			Presenter::SignalKey => $flow['legacySignal'],
		]);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame($entityCountBefore, $this->rowCount($table));
		self::assertSame($changeLogCountBefore, $this->rowCount(ChangeLogTableMap::TABLE_NAME));

		$response = $this->submitConfirmedCreate((string) $flow['presenter'], (string) $flow['button'], [
			'action' => $flow['action'] ?? 'default',
		], $html);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame($entityCountBefore + 1, $this->rowCount($table));
		self::assertSame($changeLogCountBefore + 1, $this->rowCount(ChangeLogTableMap::TABLE_NAME));

		$createdRow = $this->fetchLatestRow($table);
		$this->assertCreatedEntityDefaults((string) $flow['assertion'], $createdRow, $adminId);
		$this->assertLatestChangeLog($flow, (int) $createdRow->id);
	}

	public function testTodoClosedActionRendersPostCreateForm(): void
	{
		$this->loginAs(UserRole::ADMIN);

		$html = $this->renderPresenter('Admin:Todo', ['action' => 'closed']);

		self::assertStringContainsString('Vytvoriť novú úlohu', $html);
		self::assertStringContainsString('Naozaj chcete vytvoriť novú úlohu?', $html);
		self::assertStringNotContainsString('do=create', $html);
		$this->extractFormBySubmitLabel($html, 'Vytvoriť novú úlohu');
	}

	public function testFamilyUpdateCreateTurnusRequiresConfirmedPostAndLegacyGetDoesNotCreate(): void
	{
		$adminId = $this->loginAs(UserRole::ADMIN);
		$partnerId = TestDatabase::createPartner();
		$managerId = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'family.manager@example.test']);
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_PARTNER_ID => $partnerId,
			FamilyTableMap::COL_USER_ID => $managerId,
		]);
		$flow = ['presenter' => 'Admin:Family'];

		$response = $this->runFormRequest((string) $flow['presenter'], 'GET', [
			'action' => 'update',
			'id' => $familyId,
			'tab' => 'main',
		]);
		self::assertInstanceOf(TextResponse::class, $response);
		$html = $this->sendTextResponse($response);

		self::assertStringContainsString('Vytvoriť novú evidenciu', $html);
		self::assertStringContainsString('Naozaj chcete vytvoriť novú evidenciu?', $html);
		self::assertStringNotContainsString('do=createTurnus', $html);

		$turnusCountBefore = $this->rowCount(TurnusTableMap::TABLE_NAME);
		$changeLogCountBefore = $this->rowCount(ChangeLogTableMap::TABLE_NAME);

		$response = $this->runFormRequest((string) $flow['presenter'], 'GET', [
			'action' => 'update',
			'id' => $familyId,
			'tab' => 'main',
			Presenter::SignalKey => 'createTurnus',
			'familyId' => $familyId,
		]);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame($turnusCountBefore, $this->rowCount(TurnusTableMap::TABLE_NAME));
		self::assertSame($changeLogCountBefore, $this->rowCount(ChangeLogTableMap::TABLE_NAME));

		$response = $this->submitConfirmedCreate((string) $flow['presenter'], 'Vytvoriť novú evidenciu', [
			'action' => 'update',
			'id' => $familyId,
			'tab' => 'main',
		], $html);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame($turnusCountBefore + 1, $this->rowCount(TurnusTableMap::TABLE_NAME));
		self::assertSame($changeLogCountBefore + 1, $this->rowCount(ChangeLogTableMap::TABLE_NAME));

		$createdRow = $this->fetchLatestRow(TurnusTableMap::TABLE_NAME);
		self::assertSame($familyId, (int) $createdRow->{TurnusTableMap::COL_FAMILY_ID});
		self::assertSame($adminId, (int) $createdRow->{TurnusTableMap::COL_USER_CREATED});
		self::assertSame($partnerId, (int) $createdRow->{TurnusTableMap::COL_PARTNER_ID});
		self::assertSame($managerId, (int) $createdRow->{TurnusTableMap::COL_USER_ID});
		self::assertSame(date('Y-m-d'), $createdRow->{TurnusTableMap::COL_DATE_CREATED}->format('Y-m-d'));
		$this->assertLatestChangeLog([
			'auditContext' => 'turnus.update',
			'auditTable' => TurnusTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created', 'created_from' => 'family', 'family_id' => $familyId],
		], (int) $createdRow->id);
	}

	public function testFamilyUpdateCreateProposalRequiresConfirmedPostAndLegacyGetDoesNotCreate(): void
	{
		$adminId = $this->loginAs(UserRole::ADMIN);
		$familyId = TestDatabase::createFamily();
		$flow = ['presenter' => 'Admin:Family'];

		$response = $this->runFormRequest((string) $flow['presenter'], 'GET', [
			'action' => 'update',
			'id' => $familyId,
			'tab' => 'proposals',
		]);
		self::assertInstanceOf(TextResponse::class, $response);
		$html = $this->sendTextResponse($response);

		self::assertStringContainsString('Vytvoriť nový návrh', $html);
		self::assertStringContainsString('Naozaj chceš vytvoriť návrh pre rodinu?', $html);
		self::assertStringNotContainsString('do=createProposal', $html);

		$proposalCountBefore = $this->rowCount(FamilyProposalTableMap::TABLE_NAME);
		$changeLogCountBefore = $this->rowCount(ChangeLogTableMap::TABLE_NAME);

		$response = $this->runFormRequest((string) $flow['presenter'], 'GET', [
			'action' => 'update',
			'id' => $familyId,
			'tab' => 'proposals',
			Presenter::SignalKey => 'createProposal',
			'familyId' => $familyId,
		]);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame($proposalCountBefore, $this->rowCount(FamilyProposalTableMap::TABLE_NAME));
		self::assertSame($changeLogCountBefore, $this->rowCount(ChangeLogTableMap::TABLE_NAME));

		$response = $this->submitConfirmedCreate((string) $flow['presenter'], 'Vytvoriť nový návrh', [
			'action' => 'update',
			'id' => $familyId,
			'tab' => 'proposals',
		], $html);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame($proposalCountBefore + 1, $this->rowCount(FamilyProposalTableMap::TABLE_NAME));
		self::assertSame($changeLogCountBefore + 1, $this->rowCount(ChangeLogTableMap::TABLE_NAME));

		$createdRow = $this->fetchLatestRow(FamilyProposalTableMap::TABLE_NAME);
		self::assertSame($familyId, (int) $createdRow->{FamilyProposalTableMap::COL_FAMILY_ID});
		self::assertSame($adminId, (int) $createdRow->{FamilyProposalTableMap::COL_USER_CREATED});
		$this->assertLatestChangeLog([
			'auditContext' => 'proposal.update',
			'auditTable' => FamilyProposalTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created', 'created_from' => 'family', 'family_id' => $familyId],
		], (int) $createdRow->id);
	}

	public function testBabysitterUpdateCreateTurnusRequiresConfirmedPostAndLegacyGetDoesNotCreate(): void
	{
		$adminId = $this->loginAs(UserRole::ADMIN);
		$agencyId = TestDatabase::createAgency();
		$babysitterId = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_AGENCY_ID => $agencyId]);
		$flow = ['presenter' => 'Admin:Babysitter'];

		$response = $this->runFormRequest((string) $flow['presenter'], 'GET', [
			'action' => 'update',
			'id' => $babysitterId,
			'tab' => 'main',
		]);
		self::assertInstanceOf(TextResponse::class, $response);
		$html = $this->sendTextResponse($response);

		self::assertStringContainsString('Vytvoriť novú evidenciu', $html);
		self::assertStringContainsString('Naozaj chcete vytvoriť novú evidenciu?', $html);
		self::assertStringNotContainsString('do=createTurnus', $html);

		$turnusCountBefore = $this->rowCount(TurnusTableMap::TABLE_NAME);
		$changeLogCountBefore = $this->rowCount(ChangeLogTableMap::TABLE_NAME);

		$response = $this->runFormRequest((string) $flow['presenter'], 'GET', [
			'action' => 'update',
			'id' => $babysitterId,
			'tab' => 'main',
			Presenter::SignalKey => 'createTurnus',
			'babysitterId' => $babysitterId,
		]);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame($turnusCountBefore, $this->rowCount(TurnusTableMap::TABLE_NAME));
		self::assertSame($changeLogCountBefore, $this->rowCount(ChangeLogTableMap::TABLE_NAME));

		$response = $this->submitConfirmedCreate((string) $flow['presenter'], 'Vytvoriť novú evidenciu', [
			'action' => 'update',
			'id' => $babysitterId,
			'tab' => 'main',
		], $html);

		self::assertInstanceOf(RedirectResponse::class, $response);
		self::assertSame($turnusCountBefore + 1, $this->rowCount(TurnusTableMap::TABLE_NAME));
		self::assertSame($changeLogCountBefore + 1, $this->rowCount(ChangeLogTableMap::TABLE_NAME));

		$createdRow = $this->fetchLatestRow(TurnusTableMap::TABLE_NAME);
		self::assertSame($babysitterId, (int) $createdRow->{TurnusTableMap::COL_BABYSITTER_ID});
		self::assertSame($adminId, (int) $createdRow->{TurnusTableMap::COL_USER_CREATED});
		self::assertSame($agencyId, (int) $createdRow->{TurnusTableMap::COL_AGENCY_ID});
		self::assertSame(date('Y-m-d'), $createdRow->{TurnusTableMap::COL_DATE_CREATED}->format('Y-m-d'));
		$this->assertLatestChangeLog([
			'auditContext' => 'turnus.update',
			'auditTable' => TurnusTableMap::TABLE_NAME,
			'metadata' => ['action' => 'created', 'created_from' => 'babysitter', 'babysitter_id' => $babysitterId],
		], (int) $createdRow->id);
	}

	/**
	 * The form of the detail sent to the list, where no record is open.
	 */
	#[DataProvider('turnusSources')]
	public function testTurnusIsNotCreatedWithoutAnOpenRecord(string $presenter, string $table): void
	{
		$this->loginAs(UserRole::ADMIN);
		$id = $table === FamilyTableMap::TABLE_NAME ? TestDatabase::createFamily() : TestDatabase::createBabysitter();
		$response = $this->runFormRequest($presenter, 'GET', ['action' => 'update', 'id' => $id, 'tab' => 'main']);
		self::assertInstanceOf(TextResponse::class, $response);

		try {
			$this->submitConfirmedCreate($presenter, 'Vytvoriť novú evidenciu', ['action' => 'default'], $this->sendTextResponse($response));
			self::fail('The request has to end with an error.');
		} catch (BadRequestException $exception) {
			self::assertSame(404, $exception->getHttpCode());
		}

		self::assertSame(0, $this->rowCount(TurnusTableMap::TABLE_NAME));
		self::assertSame(0, $this->rowCount(ChangeLogTableMap::TABLE_NAME));
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function turnusSources(): iterable
	{
		yield 'family' => ['Admin:Family', FamilyTableMap::TABLE_NAME];
		yield 'babysitter' => ['Admin:Babysitter', OpatrovatelkaTableMap::TABLE_NAME];
	}

	/**
	 * @param array<string, mixed> $flow
	 */
	private function renderFlow(array $flow): string
	{
		$response = $this->runFormRequest((string) $flow['presenter'], 'GET', [
			'action' => $flow['action'] ?? 'default',
		]);
		self::assertInstanceOf(TextResponse::class, $response);

		return $this->sendTextResponse($response);
	}

	private function rowCount(string $table): int
	{
		return $this->getDatabase()->table($table)->count('*');
	}

	private function fetchLatestRow(string $table): ActiveRow
	{
		$row = $this->getDatabase()
			->table($table)
			->order('id DESC')
			->fetch();
		self::assertInstanceOf(ActiveRow::class, $row);

		return $row;
	}

	private function assertCreatedEntityDefaults(string $assertion, ActiveRow $row, int $adminId): void
	{
		switch ($assertion) {
			case 'family':
				self::assertSame(1, (int) $row->{FamilyTableMap::COL_TYPE});
				break;
			case 'project':
				self::assertSame(2, (int) $row->{FamilyTableMap::COL_TYPE});
				break;
			case 'babysitter':
				self::assertSame(1, (int) $row->{OpatrovatelkaTableMap::COL_TYPE});
				break;
			case 'worker':
				self::assertSame(2, (int) $row->{OpatrovatelkaTableMap::COL_TYPE});
				break;
			case 'turnus':
				self::assertSame($adminId, (int) $row->{TurnusTableMap::COL_USER_CREATED});
				break;
			case 'todo':
				self::assertSame($adminId, (int) $row->{TodoClientTableMap::COL_TODO_FROM_USER});
				break;
			case 'country':
				self::assertSame(1, (int) $row->{CountryTableMap::COL_ACTIVE});
				break;
			case 'user-management':
				self::assertSame(UserRole::DEALER_JUNIOR->getPermissionId(), (int) $row->{UserTableMap::COL_PERMISSION});
				break;
			default:
				self::assertNotSame(0, (int) $row->id);
		}

		if ($assertion === 'family' || $assertion === 'project') {
			self::assertSame(0, (int) $row->{FamilyTableMap::COL_DELETED});
		}
		if ($assertion === 'babysitter' || $assertion === 'worker') {
			self::assertSame(1, (int) $row->{OpatrovatelkaTableMap::COL_ACTIVE});
		}
		if ($assertion === 'user-management') {
			self::assertSame(1, (int) $row->{UserTableMap::COL_ACTIVE});
		}
	}

	/**
	 * @param array<string, mixed> $flow
	 */
	private function assertLatestChangeLog(array $flow, int $entityId): void
	{
		$log = $this->fetchLatestRow(ChangeLogTableMap::TABLE_NAME);

		self::assertSame((string) $flow['auditContext'], $log->{ChangeLogTableMap::COL_CONTEXT});
		self::assertSame((string) $flow['auditTable'], $log->{ChangeLogTableMap::COL_ENTITY_TABLE});
		self::assertSame($entityId, (int) $log->{ChangeLogTableMap::COL_ENTITY_ID});
		self::assertJsonStringEqualsJsonString(
			json_encode($flow['metadata'], JSON_THROW_ON_ERROR),
			(string) $log->{ChangeLogTableMap::COL_METADATA},
		);
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');

		parent::tearDown();
	}
}
