<?php declare(strict_types=1);

namespace Tests\Api;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\BabysitterDiseaseTableMap;
use App\Model\Table\BabysitterQualificationTableMap;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\FileTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Dom\HTMLDocument;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request as ApplicationRequest;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\UI\Presenter;
use Nette\Http\Helpers;
use Nette\Http\IResponse;
use Nette\Http\Request as HttpRequest;
use Nette\Http\UrlScript;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\PresenterWorkflowTrait;

/**
 * What a hand-made autosave request may write (SEC-015): only into a record its page would open,
 * and into a list field only a value that exists in that list.
 */
final class AutosaveWhitelistContractTest extends DatabaseTestCase
{
	use PresenterWorkflowTrait;

	private const int MissingId = 987654;

	/**
	 * @return iterable<string, array{string, string, string, string, string, array<string, int>}>
	 */
	public static function deletedRecords(): iterable
	{
		$inactive = [OpatrovatelkaTableMap::COL_ACTIVE => 0];
		$deleted = [FamilyTableMap::COL_DELETED => 1];

		yield 'babysitter main' => ['Admin:Babysitter', 'babysitter.main', 'notice', 'x', OpatrovatelkaTableMap::TABLE_NAME, $inactive];
		yield 'babysitter address' => ['Admin:Babysitter', 'babysitter.address', 'name', 'x', OpatrovatelkaTableMap::TABLE_NAME, $inactive];
		yield 'babysitter education' => ['Admin:Babysitter', 'babysitter.education', 'courseDetail', 'x', OpatrovatelkaTableMap::TABLE_NAME, $inactive];
		yield 'babysitter hhs' => ['Admin:Babysitter', 'babysitter.hhs', 'hhs_contact_phone', 'x', OpatrovatelkaTableMap::TABLE_NAME, $inactive];
		yield 'babysitter profile' => ['Admin:Babysitter', 'babysitter.profile', 'timeScale', 'x', OpatrovatelkaTableMap::TABLE_NAME, $inactive];
		yield 'babysitter pdf' => ['Admin:Babysitter', 'babysitter.pdf', 'profilShowContact', '1', OpatrovatelkaTableMap::TABLE_NAME, $inactive];
		yield 'family short info' => ['Admin:Family', 'family.shortInfo', 'deProjectNumber', 'x', FamilyTableMap::TABLE_NAME, $deleted];
		yield 'family info' => ['Admin:Family', 'family.info', 'phone', 'x', FamilyTableMap::TABLE_NAME, $deleted];
		yield 'family address' => ['Admin:Family', 'family.address', 'city', 'x', FamilyTableMap::TABLE_NAME, $deleted];
		yield 'agency' => ['Admin:Agency', 'agency.update', 'name', 'x', AgencyTableMap::TABLE_NAME, $inactive];
		yield 'partner' => ['Admin:Partner', 'partner.update', 'name', 'x', PartnerTableMap::TABLE_NAME, $inactive];
		yield 'country' => ['Admin:Country', 'country.update', 'name', 'x', CountryTableMap::TABLE_NAME, $inactive];
		yield 'proposal' => ['Admin:Proposal', 'proposal.update', 'notice', 'x', FamilyProposalTableMap::TABLE_NAME, $deleted];
		yield 'turnus' => ['Admin:Turnus', 'turnus.update', 'notice', 'x', TurnusTableMap::TABLE_NAME, $deleted];
		yield 'turnus A1' => ['Admin:Turnus', 'turnus.statusA1', 'statusA1', '1', TurnusTableMap::TABLE_NAME, $deleted];
	}

	/**
	 * @param array<string, int> $deleted
	 */
	#[DataProvider('deletedRecords')]
	public function testDeletedRecordIsNotWritten(string $presenter, string $context, string $field, string $value, string $table, array $deleted): void
	{
		$this->loginAs(UserRole::CEO);
		$living = $this->createRecord($table, []);
		self::assertSame(['success' => true], $this->autosave($presenter, $context, $living, $field, $value), 'The same request must work for a living record.');
		$logged = $this->countChanges();

		$id = $this->createRecord($table, $deleted);
		$before = $this->readRow($table, $id);
		foreach ([$id, self::MissingId] as $sentId) {
			self::assertFalse($this->autosave($presenter, $context, $sentId, $field, $value)['success']);
		}
		self::assertSame($before, $this->readRow($table, $id));
		self::assertSame($logged, $this->countChanges());
	}

	/**
	 * @return iterable<string, array{string, array<string, string>, string, string, string}>
	 */
	public static function formsWithLists(): iterable
	{
		yield 'agency' => ['Admin:Agency', [], 'agencyUpdateForm', 'agency.update', AgencyTableMap::TABLE_NAME];
		yield 'partner' => ['Admin:Partner', [], 'partnerUpdateForm', 'partner.update', PartnerTableMap::TABLE_NAME];
		yield 'proposal' => ['Admin:Proposal', [], 'proposalUpdateForm', 'proposal.update', FamilyProposalTableMap::TABLE_NAME];
		yield 'todo' => ['Admin:Todo', [], 'todoUpdateForm', 'todo.update', TodoClientTableMap::TABLE_NAME];
		yield 'turnus' => ['Admin:Turnus', [], 'turnusUpdateForm', 'turnus.update', TurnusTableMap::TABLE_NAME];
		yield 'turnus A1' => ['Admin:Turnus', [], 'turnusStatusA1Form', 'turnus.statusA1', TurnusTableMap::TABLE_NAME];
		yield 'babysitter main' => ['Admin:Babysitter', ['tab' => 'main'], 'babysitterMainForm', 'babysitter.main', OpatrovatelkaTableMap::TABLE_NAME];
		yield 'babysitter address' => ['Admin:Babysitter', ['tab' => 'info'], 'babysitterAddressForm', 'babysitter.address', OpatrovatelkaTableMap::TABLE_NAME];
		yield 'babysitter education' => ['Admin:Babysitter', ['tab' => 'education'], 'babysitterEducationForm', 'babysitter.education', OpatrovatelkaTableMap::TABLE_NAME];
		yield 'babysitter profile' => ['Admin:Babysitter', ['tab' => 'profil'], 'babysitterProfileForm', 'babysitter.profile', OpatrovatelkaTableMap::TABLE_NAME];
		yield 'babysitter pdf' => ['Admin:Babysitter', ['tab' => 'pdf'], 'babysitterPdfForm', 'babysitter.pdf', OpatrovatelkaTableMap::TABLE_NAME];
		yield 'family short info' => ['Admin:Family', ['tab' => 'main'], 'familyShortInfoForm', 'family.shortInfo', FamilyTableMap::TABLE_NAME];
		yield 'family info' => ['Admin:Family', ['tab' => 'main'], 'familyInfoForm', 'family.info', FamilyTableMap::TABLE_NAME];
		yield 'user access' => ['Admin:UserManagement', [], 'userAccessUpdateForm', 'user.access', UserTableMap::TABLE_NAME];
	}

	/**
	 * Whatever the form offers can be saved, "---" only where the form has it, and nothing from outside the list.
	 *
	 * @param array<string, string> $params
	 */
	#[DataProvider('formsWithLists')]
	public function testListFieldAcceptsOnlyValuesOfItsList(string $presenter, array $params, string $component, string $context, string $table): void
	{
		$this->loginAs(UserRole::ADMIN);
		$formerColleague = TestDatabase::createUser([UserTableMap::COL_EMAIL => 'former@example.test', UserTableMap::COL_PERMISSION => 3, UserTableMap::COL_ACTIVE => 0]);
		$formerBabysitter = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-OLD', OpatrovatelkaTableMap::COL_ACTIVE => 0]);
		$id = $this->createRecord($table, match ($table) {
			TurnusTableMap::TABLE_NAME => [TurnusTableMap::COL_USER_ID => $formerColleague],
			TodoClientTableMap::TABLE_NAME => [TodoClientTableMap::COL_TODO_TO_USER_1 => $formerColleague, TodoClientTableMap::COL_BABYSITTER_ID => $formerBabysitter],
			FamilyTableMap::TABLE_NAME => [FamilyTableMap::COL_USER_ID => $formerColleague],
			FamilyProposalTableMap::TABLE_NAME => [FamilyProposalTableMap::COL_BABYSITTER_ID => $formerBabysitter],
			default => [],
		});

		$html = $this->renderPresenter($presenter, $params + ['action' => 'update', 'id' => $id]);
		$selects = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->querySelectorAll('#frm-' . $component . ' select');
		self::assertGreaterThan(0, $selects->length);

		foreach ($selects as $select) {
			$field = (string) $select->getAttribute('name');
			$offered = [];
			foreach ($select->querySelectorAll('option') as $option) {
				$offered[] = (string) $option->getAttribute('value');
			}
			$selected = (string) $select->querySelector('option[selected]')?->getAttribute('value');

			$before = $this->readRow($table, $id);
			$logged = $this->countChanges();
			foreach (array_diff([(string) self::MissingId, '-1', '1x', 'abc', '0'], $offered) as $foreign) {
				self::assertFalse($this->autosave($presenter, $context, $id, $field, $foreign)['success'], $field . ' = ' . $foreign);
			}
			self::assertFalse($this->autosave($presenter, $context, $id, $field, ['1'])['success'], $field . ' = array');
			self::assertSame($before, $this->readRow($table, $id), $field);
			self::assertSame($logged, $this->countChanges(), $field);

			foreach ([...$offered, $selected] as $value) {
				self::assertSame(['success' => true], $this->autosave($presenter, $context, $id, $field, $value), $field . ' = ' . $value);
			}
		}
	}

	/**
	 * @return iterable<string, array{string, string, string}>
	 */
	public static function formsWithFamily(): iterable
	{
		yield 'turnus' => ['Admin:Turnus', 'turnus.update', TurnusTableMap::TABLE_NAME];
		yield 'todo' => ['Admin:Todo', 'todo.update', TodoClientTableMap::TABLE_NAME];
	}

	/**
	 * A deleted family stays where it already is stored, but nobody can choose it.
	 */
	#[DataProvider('formsWithFamily')]
	public function testDeletedFamilyCannotBeChosenButTheStoredOneStays(string $presenter, string $context, string $table): void
	{
		$this->loginAs(UserRole::ADMIN);
		$livingId = TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Nezmazana']);
		$deletedId = TestDatabase::createFamily([FamilyTableMap::COL_SURNAME => 'Zmazana', FamilyTableMap::COL_DELETED => 1]);

		$id = $this->createRecord($table, ['family_id' => $livingId]);
		$before = $this->readRow($table, $id);
		self::assertFalse($this->autosave($presenter, $context, $id, 'familyId', (string) $deletedId)['success']);
		self::assertSame($before, $this->readRow($table, $id));

		$id = $this->createRecord($table, ['family_id' => $deletedId]);
		self::assertSame(['success' => true], $this->autosave($presenter, $context, $id, 'familyId', (string) $deletedId));
		self::assertSame(0, $this->countChanges());

		self::assertSame(['success' => true], $this->autosave($presenter, $context, $id, 'familyId', (string) $livingId));
		self::assertSame((string) $livingId, $this->readRow($table, $id)['family_id']);
		$change = $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->fetch();
		self::assertNotNull($change);
		self::assertStringContainsString('Zmazana', (string) $change->{ChangeLogTableMap::COL_OLD_VALUE_LABEL}, 'The log names the deleted family too.');
	}

	public function testBabysitterTypeCannotBeEmptied(): void
	{
		$this->loginAs(UserRole::CEO);
		$id = TestDatabase::createBabysitter();

		foreach (['0', ''] as $empty) {
			self::assertFalse($this->autosave('Admin:Babysitter', 'babysitter.main', $id, 'type', $empty)['success']);
		}
		self::assertSame('1', $this->readRow(OpatrovatelkaTableMap::TABLE_NAME, $id)[OpatrovatelkaTableMap::COL_TYPE]);
		self::assertSame(0, $this->countChanges());
	}

	public function testOldCardWithoutATypeCanBeOpenedAndRepaired(): void
	{
		$this->loginAs(UserRole::CEO);
		$id = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_TYPE => 0]);

		$html = $this->renderPresenter('Admin:Babysitter', ['action' => 'update', 'tab' => 'main', 'id' => $id]);
		$select = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->querySelector('#frm-babysitterMainForm select[name="type"]');
		self::assertNotNull($select);
		$values = [];
		foreach ($select->querySelectorAll('option') as $option) {
			$values[] = (string) $option->getAttribute('value');
		}
		self::assertSame(['', '1', '2'], $values);

		self::assertSame(['success' => true], $this->autosave('Admin:Babysitter', 'babysitter.main', $id, 'type', '2'));
		self::assertSame('2', $this->readRow(OpatrovatelkaTableMap::TABLE_NAME, $id)[OpatrovatelkaTableMap::COL_TYPE]);
	}

	/**
	 * @return iterable<string, array{string, string, string, string, string}>
	 */
	public static function checkboxLists(): iterable
	{
		yield 'diseases' => ['babysitter.profile', 'diseaseIds', BabysitterDiseaseTableMap::TABLE_NAME, BabysitterDiseaseTableMap::COL_BABYSITTER_ID, BabysitterDiseaseTableMap::COL_DISEASE_ID];
		yield 'qualifications' => ['babysitter.workProfile', 'qualificationIds', BabysitterQualificationTableMap::TABLE_NAME, BabysitterQualificationTableMap::COL_BABYSITTER_ID, BabysitterQualificationTableMap::COL_WORK_POSITION_ID];
	}

	#[DataProvider('checkboxLists')]
	public function testCheckboxListLinksOnlyAnExistingItemToALivingRecord(string $context, string $field, string $table, string $ownerColumn, string $itemColumn): void
	{
		$this->loginAs(UserRole::CEO);
		$living = TestDatabase::createBabysitter();
		$deleted = TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-DEL', OpatrovatelkaTableMap::COL_ACTIVE => 0]);
		$check = fn (int $owner, int $item, bool $checked): bool => $this->autosave('Admin:Babysitter', $context, $owner, $field, (string) $item, [
			'__autosave_checked' => $checked ? '1' : '0',
			'__autosave_item_id' => (string) $item,
		])['success'];

		self::assertFalse($check($deleted, 1, true));
		self::assertFalse($check(self::MissingId, 1, true));
		self::assertFalse($check($living, self::MissingId, true));
		self::assertSame(0, $this->getDatabase()->table($table)->count('*'));
		self::assertSame(0, $this->countChanges());

		self::assertTrue($check($living, 1, true));
		self::assertSame(1, $this->getDatabase()->table($table)->count('*'));

		// A link to an item that has left the list since can still be removed.
		TestDatabase::insert($table, [$ownerColumn => $living, $itemColumn => self::MissingId]);
		self::assertTrue($check($living, self::MissingId, false));
		self::assertTrue($check($living, 1, false));
		self::assertSame(0, $this->getDatabase()->table($table)->count('*'));
	}

	public function testDeletedDocumentIsNotWritten(): void
	{
		$this->loginAs(UserRole::CEO);
		$ownerId = TestDatabase::createBabysitter();
		$fileId = TestDatabase::createFile([FileTableMap::COL_DIR => 'babysitters/' . $ownerId, FileTableMap::COL_ACTIVE => 0]);
		$before = $this->readRow(FileTableMap::TABLE_NAME, $fileId);

		self::assertFalse($this->autosave('Admin:Babysitter', 'documents.babysitter', $fileId, 'notice', 'x', routeId: $ownerId)['success']);
		self::assertSame($before, $this->readRow(FileTableMap::TABLE_NAME, $fileId));
	}

	/**
	 * @param array<string, int> $columns
	 */
	private function createRecord(string $table, array $columns): int
	{
		return match ($table) {
			OpatrovatelkaTableMap::TABLE_NAME => TestDatabase::createBabysitter($columns),
			FamilyTableMap::TABLE_NAME => TestDatabase::createFamily($columns),
			AgencyTableMap::TABLE_NAME => TestDatabase::createAgency($columns),
			PartnerTableMap::TABLE_NAME => TestDatabase::createPartner($columns),
			CountryTableMap::TABLE_NAME => TestDatabase::createCountry($columns),
			TurnusTableMap::TABLE_NAME => TestDatabase::createTurnus($columns),
			UserTableMap::TABLE_NAME => TestDatabase::createUser($columns + [UserTableMap::COL_EMAIL => 'edited@example.test', UserTableMap::COL_PERMISSION => 3]),
			TodoClientTableMap::TABLE_NAME => TestDatabase::insert($table, $columns + [TodoClientTableMap::COL_TITLE => 'Úloha', TodoClientTableMap::COL_STATUS => 1]),
			FamilyProposalTableMap::TABLE_NAME => TestDatabase::insert($table, $columns + [
				FamilyProposalTableMap::COL_FAMILY_ID => TestDatabase::createFamily(),
				FamilyProposalTableMap::COL_BABYSITTER_ID => 0,
				FamilyProposalTableMap::COL_STATUS => 1,
				FamilyProposalTableMap::COL_DELETED => 0,
			]),
			default => self::fail('Unknown table ' . $table),
		};
	}

	/**
	 * The request sent to the action `default`, where no page loads the record first.
	 *
	 * @param string|list<string> $value
	 * @param array<string, string> $extra
	 * @return array{success: bool, message?: string}
	 */
	private function autosave(string $presenterName, string $context, int $id, string $field, string|array $value, array $extra = [], ?int $routeId = null): array
	{
		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(
			new UrlScript('https://opatrovatelky.local/'),
			['id' => (string) $id, '__autosave_context' => $context, '__autosave_field' => $field, '__autosave_value' => $value] + $extra,
			[],
			[Helpers::StrictCookieName => '1'],
			['X-Requested-With' => 'XMLHttpRequest'],
			'POST',
		));
		$container->getByType(IResponse::class)->setCode(IResponse::S200_OK);

		$presenter = $container->getByType(IPresenterFactory::class)->createPresenter($presenterName);
		self::assertInstanceOf(Presenter::class, $presenter);
		$presenter->autoCanonicalize = false;
		$response = $presenter->run(new ApplicationRequest($presenterName, 'POST', [
			'action' => 'default',
			'id' => (string) ($routeId ?? $id),
			Presenter::SignalKey => 'autosavePartial',
		]));

		self::assertInstanceOf(JsonResponse::class, $response, $context . ' ' . $field);
		$payload = (array) $response->getPayload();
		self::assertIsBool($payload['success'] ?? null);

		return $payload;
	}

	/**
	 * @return array<string, string>
	 */
	private function readRow(string $table, int $id): array
	{
		$row = $this->getDatabase()->query('SELECT * FROM ?name WHERE id = ?', $table, $id)->fetch();
		self::assertNotNull($row);

		return array_map(static fn (mixed $value): string => $value instanceof \DateTimeInterface ? $value->format('c') : (string) $value, (array) $row);
	}

	private function countChanges(): int
	{
		return $this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->count('*');
	}

	protected function tearDown(): void
	{
		$this->logout();
		$this->getContainer()->removeService('http.request');

		parent::tearDown();
	}
}
