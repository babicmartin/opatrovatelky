<?php declare(strict_types=1);

namespace Tests\Api;

use App\Model\Enum\UserRole\UserRole;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\TranslateTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Dom\Element;
use Dom\HTMLDocument;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request as ApplicationRequest;
use Nette\Application\Response;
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
 * Forms saved only field by field (SEC-009, SEC-021, SEC-038): every visible control is saved and logged by its own
 * autosave request, and a whole form sent by hand writes nothing, whatever ID it names.
 */
final class AutosaveOnlyFormsContractTest extends DatabaseTestCase
{
	use PresenterWorkflowTrait;

	private const string NewDate = '05.03.2027';
	private const string NewColour = '#00aa55';
	private const string NewEmail = '7.new@example.test';

	/** Lookup tables that TestDatabase seeds with a single row. */
	private const array OneRowLookups = [
		'sn_select_accommodation_type' => 'accommodation_type',
		'sn_select_driving_licence' => 'slovak',
		'sn_select_education' => 'slovak',
		'sn_select_language' => 'slovak',
		'sn_select_work_status_staff' => 'contract',
		'sn_status_babysitters' => 'status',
		'sn_status_complaint' => 'status',
		'sn_status_documents' => 'status',
		'sn_status_documents_a1' => 'status',
		'sn_status_fa' => 'status',
		'sn_status_families' => 'status',
		'sn_status_partners' => 'status',
		'sn_status_proposal' => 'status',
	];

	/**
	 * @return iterable<string, array{string, array<string, string>, string, string, array<string, mixed>}>
	 */
	public static function forms(): iterable
	{
		$worker = [OpatrovatelkaTableMap::COL_TYPE => 2];
		$project = [FamilyTableMap::COL_TYPE => 2];

		yield 'agency' => ['Admin:Agency', [], 'agencyUpdateForm', AgencyTableMap::TABLE_NAME, []];
		yield 'partner' => ['Admin:Partner', [], 'partnerUpdateForm', PartnerTableMap::TABLE_NAME, []];
		yield 'proposal' => ['Admin:Proposal', [], 'proposalUpdateForm', FamilyProposalTableMap::TABLE_NAME, []];
		yield 'translation' => ['Admin:Translation', ['action' => 'default'], 'translationForm', TranslateTableMap::TABLE_NAME, []];
		yield 'turnus' => ['Admin:Turnus', [], 'turnusUpdateForm', TurnusTableMap::TABLE_NAME, []];
		yield 'turnus A1' => ['Admin:Turnus', [], 'turnusStatusA1Form', TurnusTableMap::TABLE_NAME, []];
		yield 'todo' => ['Admin:Todo', [], 'todoUpdateForm', TodoClientTableMap::TABLE_NAME, []];
		yield 'country' => ['Admin:Country', [], 'countryUpdateForm', CountryTableMap::TABLE_NAME, []];
		yield 'babysitter main' => ['Admin:Babysitter', ['tab' => 'main'], 'babysitterMainForm', OpatrovatelkaTableMap::TABLE_NAME, []];
		yield 'babysitter address' => ['Admin:Babysitter', ['tab' => 'info'], 'babysitterAddressForm', OpatrovatelkaTableMap::TABLE_NAME, []];
		yield 'babysitter education' => ['Admin:Babysitter', ['tab' => 'education'], 'babysitterEducationForm', OpatrovatelkaTableMap::TABLE_NAME, []];
		yield 'babysitter profile' => ['Admin:Babysitter', ['tab' => 'profil'], 'babysitterProfileForm', OpatrovatelkaTableMap::TABLE_NAME, []];
		yield 'worker profile' => ['Admin:Babysitter', ['tab' => 'profil'], 'babysitterProfileForm', OpatrovatelkaTableMap::TABLE_NAME, $worker];
		yield 'babysitter work profile' => ['Admin:Babysitter', ['tab' => 'work-profile'], 'babysitterWorkProfileForm', OpatrovatelkaTableMap::TABLE_NAME, []];
		yield 'babysitter pdf' => ['Admin:Babysitter', ['tab' => 'pdf'], 'babysitterPdfForm', OpatrovatelkaTableMap::TABLE_NAME, []];
		yield 'family info' => ['Admin:Family', ['tab' => 'main'], 'familyInfoForm', FamilyTableMap::TABLE_NAME, []];
		yield 'family short info' => ['Admin:Family', ['tab' => 'main'], 'familyShortInfoForm', FamilyTableMap::TABLE_NAME, []];
		yield 'family address' => ['Admin:Family', ['tab' => 'info'], 'familyAddressForm', FamilyTableMap::TABLE_NAME, []];
		yield 'project info' => ['Admin:Family', ['tab' => 'main'], 'familyInfoForm', FamilyTableMap::TABLE_NAME, $project];
		yield 'project short info' => ['Admin:Family', ['tab' => 'main'], 'familyShortInfoForm', FamilyTableMap::TABLE_NAME, $project];
		yield 'project address' => ['Admin:Family', ['tab' => 'info'], 'familyAddressForm', FamilyTableMap::TABLE_NAME, $project];
		yield 'project description' => ['Admin:Family', ['tab' => 'main'], 'familyProjectInfoForm', FamilyTableMap::TABLE_NAME, $project];
		yield 'user profile' => ['Admin:UserManagement', [], 'userProfileUpdateForm', UserTableMap::TABLE_NAME, []];
		yield 'user access' => ['Admin:UserManagement', [], 'userAccessUpdateForm', UserTableMap::TABLE_NAME, []];
	}

	/**
	 * @param array<string, string> $params
	 * @param array<string, mixed> $columns
	 */
	#[DataProvider('forms')]
	public function testEveryVisibleControlIsSavedAndLoggedOnItsOwn(string $presenter, array $params, string $component, string $table, array $columns): void
	{
		$this->prepareOptions();
		$id = $this->createRecord($table, $columns);
		$form = $this->renderForm($presenter, $params, $component, $id);
		$controls = $form->querySelectorAll('input[name]:not([type="hidden"]):not([type="submit"]), select, textarea');
		self::assertGreaterThan(0, $controls->length);

		$saved = [];
		foreach ($controls as $control) {
			$name = rtrim((string) $control->getAttribute('name'), '[]');
			self::assertNotNull($control->closest('.js-autosave-control'), $name . ' is not watched by autosaveForm.js');
			$isList = str_ends_with((string) $control->getAttribute('name'), '[]');
			if (isset($saved[$name]) || ($isList && $control->getAttribute('value') === '0')) {
				continue; // one real item of a checkbox list is enough, "---" stands for none
			}

			$value = self::newValue($control);
			$before = $this->readRow($table, $id);
			$logged = $this->countChanges();
			$response = $this->send($presenter, $params + ['id' => (string) $id], [
				'_do' => 'autosavePartial',
				'id' => (string) $id,
				'__autosave_context' => self::contextOf($form),
				'__autosave_field' => $name,
				'__autosave_value' => $value,
			] + ($isList ? ['__autosave_checked' => '1', '__autosave_item_id' => (string) $control->getAttribute('value')] : []), ajax: true);

			self::assertInstanceOf(JsonResponse::class, $response, $name);
			self::assertSame(['success' => true], $response->getPayload(), $name);
			$changed = array_values(array_diff_assoc($this->readRow($table, $id), $before));
			self::assertCount($isList ? 0 : 1, $changed, $name . ' must change exactly its own column');
			if (!$isList) {
				self::assertTrue(str_starts_with(trim($changed[0], "'"), $value === self::NewDate ? '2027-03-05' : $value), $name . ' stored ' . $changed[0]);
			}
			self::assertSame($logged + 1, $this->countChanges(), $name . ' is missing in the change log');
			$saved[$name] = true;
		}
	}

	/**
	 * @param array<string, string> $params
	 * @param array<string, mixed> $columns
	 */
	#[DataProvider('forms')]
	public function testWholeFormSentByHandWritesNothing(string $presenter, array $params, string $component, string $table, array $columns): void
	{
		$this->prepareOptions();
		$ownId = $this->createRecord($table, $columns);
		$otherId = $this->createRecord($table, $columns);
		$form = $this->renderForm($presenter, $params, $component, $ownId);

		$post = ['save' => 'Uložiť'];
		$items = [];
		foreach ($form->querySelectorAll('input[name], select, textarea') as $control) {
			$name = (string) $control->getAttribute('name');
			if (str_ends_with($name, '[]')) {
				$items[substr($name, 0, -2)][] = (string) $control->getAttribute('value');
			} elseif ($control->getAttribute('type') === 'hidden') {
				$post[$name] = (string) $control->getAttribute('value');
			} elseif ($name !== 'save') {
				$post[$name] = self::newValue($control);
			}
		}

		$own = $this->readRow($table, $ownId);
		$other = $this->readRow($table, $otherId);
		$payloads = [];
		foreach ([$ownId, $otherId] as $sentId) {
			foreach ([false, true] as $ajax) {
				$response = $this->send($presenter, $params + ['id' => (string) $ownId], ['id' => (string) $sentId] + $post + $items, $ajax);
				if ($response instanceof JsonResponse) {
					$payloads[] = (array) $response->getPayload();
				}
			}
		}

		self::assertSame($other, $this->readRow($table, $otherId), 'The whole form was written into another record.');
		self::assertSame($own, $this->readRow($table, $ownId), 'The whole form was written into the opened record.');
		self::assertSame(0, $this->countChanges());
		foreach ($payloads as $payload) {
			self::assertArrayNotHasKey('success', $payload, 'Nothing was saved, so nothing may be confirmed.');
		}
		self::assertNull($form->querySelector('[type="submit"]'), 'The form must not offer a whole save.');
	}

	/**
	 * Every select needs an option other than the current one.
	 */
	private function prepareOptions(): void
	{
		$this->loginAs(UserRole::ADMIN);
		TestDatabase::createUser([UserTableMap::COL_EMAIL => 'dealer.option@example.test', UserTableMap::COL_PERMISSION => 5]);
		TestDatabase::createAgency();
		TestDatabase::createPartner();
		TestDatabase::createFamily([FamilyTableMap::COL_CLIENT_NUMBER => 'F-OPT']);
		TestDatabase::createBabysitter([OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-OPT', OpatrovatelkaTableMap::COL_POHLAVIE => 1]);
		foreach (self::OneRowLookups as $table => $column) {
			TestDatabase::insert($table, ['id' => 2, $column => 'Druhá možnosť']);
		}
	}

	/**
	 * @param array<string, mixed> $columns
	 */
	private function createRecord(string $table, array $columns): int
	{
		return match ($table) {
			AgencyTableMap::TABLE_NAME => TestDatabase::createAgency($columns),
			PartnerTableMap::TABLE_NAME => TestDatabase::createPartner($columns),
			TurnusTableMap::TABLE_NAME => TestDatabase::createTurnus($columns),
			OpatrovatelkaTableMap::TABLE_NAME => TestDatabase::createBabysitter($columns),
			FamilyTableMap::TABLE_NAME => TestDatabase::createFamily($columns),
			FamilyProposalTableMap::TABLE_NAME => TestDatabase::insert($table, [
				FamilyProposalTableMap::COL_FAMILY_ID => TestDatabase::createFamily(),
				FamilyProposalTableMap::COL_BABYSITTER_ID => 0,
				FamilyProposalTableMap::COL_STATUS => 1,
				FamilyProposalTableMap::COL_DELETED => 0,
			]),
			TodoClientTableMap::TABLE_NAME => TestDatabase::insert($table, [
				TodoClientTableMap::COL_TITLE => 'Zavolať rodine',
				TodoClientTableMap::COL_STATUS => 1,
			]),
			CountryTableMap::TABLE_NAME => TestDatabase::createCountry($columns),
			TranslateTableMap::TABLE_NAME => TestDatabase::insert($table, [
				TranslateTableMap::COL_SLOVAK => 'Dobrý deň',
				TranslateTableMap::COL_GERMAN => 'Guten Tag',
			]),
			UserTableMap::TABLE_NAME => TestDatabase::createUser($columns + [
				UserTableMap::COL_EMAIL => 'account.' . uniqid() . '@example.test',
				UserTableMap::COL_PERMISSION => UserRole::DEALER->getPermissionId(),
			]),
			default => self::fail('Unknown table ' . $table),
		};
	}

	/**
	 * @param array<string, string> $params
	 */
	private function renderForm(string $presenter, array $params, string $component, int $id): Element
	{
		$html = $this->renderPresenter($presenter, $params + ['action' => 'update', 'id' => $id]);
		$formId = 'frm-' . $component . ($component === 'translationForm' ? '-' . $id : '');
		$form = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8')->getElementById($formId);
		self::assertNotNull($form, 'Missing form ' . $formId);
		self::assertSame((string) $id, $form->querySelector('input[name="id"]')?->getAttribute('value'));

		return $form;
	}

	/**
	 * The same class to context map the browser uses.
	 */
	private static function contextOf(Element $form): string
	{
		$script = (string) file_get_contents(dirname(__DIR__, 2) . '/www/js/autosaveForm.js');
		preg_match_all("~'([a-z0-9-]+-form)': '([a-zA-Z0-9.]+)'~", $script, $matches);
		foreach (array_combine($matches[1], $matches[2]) as $class => $context) {
			if ($form->classList->contains($class)) {
				return $context;
			}
		}

		self::fail('autosaveForm.js knows no context for the form ' . $form->id);
	}

	/**
	 * A value every control accepts and none of the records has.
	 */
	private static function newValue(Element $control): string
	{
		if ($control->localName === 'select') {
			$selected = $control->querySelector('option[selected]')?->getAttribute('value');
			foreach ($control->querySelectorAll('option') as $option) {
				$value = (string) $option->getAttribute('value');
				if ($value !== '' && $value !== '0' && $value !== $selected) {
					return $value;
				}
			}

			self::fail('No other option in ' . $control->getAttribute('name'));
		}

		return match (true) {
			$control->classList->contains('datepicker') => self::NewDate,
			$control->getAttribute('name') === 'color' => self::NewColour,
			$control->getAttribute('type') === 'email' => self::NewEmail,
			default => '7',
		};
	}

	/**
	 * @param array<string, string> $params
	 * @param array<string, mixed> $post
	 */
	private function send(string $presenterName, array $params, array $post, bool $ajax): Response
	{
		$container = $this->getContainer();
		$container->removeService('http.request');
		$container->addService('http.request', new HttpRequest(
			new UrlScript('https://opatrovatelky.local/'),
			$post,
			[],
			[Helpers::StrictCookieName => '1'],
			['Sec-Fetch-Site' => 'same-origin'] + ($ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : []),
			'POST',
		));
		$container->getByType(IResponse::class)->setCode(IResponse::S200_OK);

		$presenter = $container->getByType(IPresenterFactory::class)->createPresenter($presenterName);
		self::assertInstanceOf(Presenter::class, $presenter);
		$presenter->autoCanonicalize = false;

		return $presenter->run(new ApplicationRequest($presenterName, 'POST', $params + ['action' => 'update'], $post));
	}

	/**
	 * @return array<string, string>
	 */
	private function readRow(string $table, int $id): array
	{
		$row = $this->getDatabase()->query('SELECT * FROM ?name WHERE id = ?', $table, $id)->fetch();
		self::assertNotNull($row);

		return array_map(static fn (mixed $value): string => $value instanceof \DateTimeInterface ? $value->format('c') : var_export($value, true), (array) $row);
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
