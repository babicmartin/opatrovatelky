<?php declare(strict_types=1);

namespace Tests\Integration\Query;

use App\Model\DTO\Audit\ChangeLogEntity;
use App\Model\DTO\Audit\ChangeLogRow;
use App\Model\Enum\Audit\ChangeLogAction;
use App\Model\Enum\Audit\ChangeLogEntityType;
use App\Model\Enum\Audit\ChangeLogSection;
use App\Model\Query\Audit\AuditUserQuery;
use App\Model\Query\Audit\ChangeLogFilter;
use App\Model\Query\Audit\ChangeLogQuery;
use App\Model\Query\PageRequest;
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
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\TranslateTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use DateTimeImmutable;
use Tests\Support\Database\TestDatabase;
use Tests\Support\PHPUnit\DatabaseTestCase;
use Tests\Support\PHPUnit\QueryCounter;

final class ChangeLogQueryTest extends DatabaseTestCase
{
	use QueryCounter;

	/** Number of changes, the page and one for each table with records. */
	private const int MaxQueries = 14;

	public function testRowCarriesTheChangeAndItsRecord(): void
	{
		$userId = TestDatabase::createUser([UserTableMap::COL_NAME => 'Admin', UserTableMap::COL_SECOND_NAME => 'Tester']);
		$babysitterId = $this->createBabysitter();
		$fileId = TestDatabase::createFile([FileTableMap::COL_DIR => 'babysitters/' . $babysitterId, FileTableMap::COL_NAME => 'profil.pdf']);
		$changeId = TestDatabase::createChangeLog([
			ChangeLogTableMap::COL_CONTEXT => 'babysitter.main',
			ChangeLogTableMap::COL_ENTITY_ID => $babysitterId,
			ChangeLogTableMap::COL_FIELD_LABEL => 'Stav',
			ChangeLogTableMap::COL_VALUE_TYPE => 'select',
			ChangeLogTableMap::COL_OLD_VALUE_ID => '1',
			ChangeLogTableMap::COL_OLD_VALUE_LABEL => 'Aktívna',
			ChangeLogTableMap::COL_NEW_VALUE_ID => '2',
			ChangeLogTableMap::COL_NEW_VALUE_LABEL => 'Výpoveď',
			ChangeLogTableMap::COL_USER_ID => $userId,
			ChangeLogTableMap::COL_CREATED_AT => '2026-06-05 14:00:00',
		]);
		$uploadId = TestDatabase::createChangeLog([
			ChangeLogTableMap::COL_CONTEXT => 'documents.babysitter',
			ChangeLogTableMap::COL_ENTITY_TABLE => FileTableMap::TABLE_NAME,
			ChangeLogTableMap::COL_ENTITY_ID => $fileId,
			ChangeLogTableMap::COL_FIELD_LABEL => 'Dokument',
			ChangeLogTableMap::COL_VALUE_TYPE => 'file',
			ChangeLogTableMap::COL_OLD_VALUE_LABEL => null,
			ChangeLogTableMap::COL_NEW_VALUE_LABEL => 'profil.pdf',
			ChangeLogTableMap::COL_METADATA => '{"action":"uploaded"}',
			ChangeLogTableMap::COL_CREATED_AT => '2026-06-05 15:00:00',
		]);

		$result = $this->query()->find(new ChangeLogFilter(), new PageRequest(1, 10));

		self::assertSame(2, $result->totalCount);
		self::assertEquals([
			new ChangeLogRow(
				id: $uploadId,
				createdAt: new DateTimeImmutable('2026-06-05 15:00:00'),
				userName: '',
				sectionLabel: 'Opatrovateľky / pracovníci',
				contextLabel: 'Dokumenty',
				entity: new ChangeLogEntity(ChangeLogEntityType::BABYSITTER, $babysitterId, 'Nová Eva (B-1)', true, 'profil.pdf'),
				fieldLabel: 'Dokument',
				valueTypeLabel: 'Súbor',
				oldValueId: null,
				oldValueLabel: null,
				newValueId: null,
				newValueLabel: 'profil.pdf',
				action: ChangeLogAction::CREATED,
			),
			new ChangeLogRow(
				id: $changeId,
				createdAt: new DateTimeImmutable('2026-06-05 14:00:00'),
				userName: 'Admin Tester',
				sectionLabel: 'Opatrovateľky / pracovníci',
				contextLabel: 'Úvod',
				entity: new ChangeLogEntity(ChangeLogEntityType::BABYSITTER, $babysitterId, 'Nová Eva (B-1)', true),
				fieldLabel: 'Stav',
				valueTypeLabel: 'Výber',
				oldValueId: '1',
				oldValueLabel: 'Aktívna',
				newValueId: '2',
				newValueLabel: 'Výpoveď',
				action: ChangeLogAction::UPDATED,
			),
		], $result->items);
		self::assertSame([$userId => 'Admin Tester'], $this->getContainer()->getByType(AuditUserQuery::class)->findChangeLogUsers());
	}

	public function testEachFilterKeepsOnlyTheMatchingChanges(): void
	{
		$userId = TestDatabase::createUser([
			UserTableMap::COL_NAME => 'Dana',
			UserTableMap::COL_SECOND_NAME => 'Menilova',
			UserTableMap::COL_EMAIL => 'dana@example.test',
			UserTableMap::COL_ACRONYM => 'DM',
		]);
		$babysitter = TestDatabase::createChangeLog([
			ChangeLogTableMap::COL_CONTEXT => 'babysitter.address',
			ChangeLogTableMap::COL_ENTITY_ID => 777,
			ChangeLogTableMap::COL_FIELD_NAME => 'city',
			ChangeLogTableMap::COL_FIELD_LABEL => 'Mesto',
			ChangeLogTableMap::COL_OLD_VALUE_LABEL => 'Viedeň',
			ChangeLogTableMap::COL_NEW_VALUE_LABEL => 'Graz',
			ChangeLogTableMap::COL_USER_ID => $userId,
			ChangeLogTableMap::COL_CREATED_AT => '2026-06-01 23:59:59',
		]);
		$document = TestDatabase::createChangeLog([
			ChangeLogTableMap::COL_CONTEXT => 'documents.babysitter',
			ChangeLogTableMap::COL_ENTITY_TABLE => FileTableMap::TABLE_NAME,
			ChangeLogTableMap::COL_ENTITY_ID => 5,
			ChangeLogTableMap::COL_METADATA => '{"action":"deleted","note":"tajne"}',
			ChangeLogTableMap::COL_CREATED_AT => '2026-06-02 00:00:00',
		]);
		$country = TestDatabase::createChangeLog([
			ChangeLogTableMap::COL_CONTEXT => 'country.update',
			ChangeLogTableMap::COL_ENTITY_TABLE => CountryTableMap::TABLE_NAME,
			ChangeLogTableMap::COL_ENTITY_ID => 6,
			ChangeLogTableMap::COL_METADATA => '{"action":"created"}',
			ChangeLogTableMap::COL_CREATED_AT => '2026-06-03 12:00:00',
		]);

		$day = new DateTimeImmutable('2026-06-02');
		foreach ([
			'user' => [new ChangeLogFilter(userId: $userId), [$babysitter]],
			'one day' => [new ChangeLogFilter(dateFrom: $day, dateTo: $day), [$document]],
			'from' => [new ChangeLogFilter(dateFrom: $day), [$country, $document]],
			'to' => [new ChangeLogFilter(dateTo: new DateTimeImmutable('2026-06-01')), [$babysitter]],
			'section with documents' => [new ChangeLogFilter(section: ChangeLogSection::BABYSITTER), [$document, $babysitter]],
			'settings' => [new ChangeLogFilter(section: ChangeLogSection::SETTINGS), [$country]],
			'created' => [new ChangeLogFilter(action: ChangeLogAction::CREATED), [$country]],
			'updated' => [new ChangeLogFilter(action: ChangeLogAction::UPDATED), [$babysitter]],
			'deleted' => [new ChangeLogFilter(action: ChangeLogAction::DELETED), [$document]],
			'ID of the record' => [new ChangeLogFilter(entity: '77'), [$babysitter]],
			'context' => [new ChangeLogFilter(text: 'country.'), [$country]],
			'table' => [new ChangeLogFilter(text: FileTableMap::TABLE_NAME), [$document]],
			'ID as text' => [new ChangeLogFilter(text: '777'), [$babysitter]],
			'field name' => [new ChangeLogFilter(text: 'cit'), [$babysitter]],
			'field label' => [new ChangeLogFilter(text: 'mesto'), [$babysitter]],
			'old value without accents' => [new ChangeLogFilter(text: 'vieden'), [$babysitter]],
			'new value' => [new ChangeLogFilter(text: 'GRAZ'), [$babysitter]],
			'metadata' => [new ChangeLogFilter(text: 'tajne'), [$document]],
			'name of the author' => [new ChangeLogFilter(text: 'Dana'), [$babysitter]],
			'surname of the author' => [new ChangeLogFilter(text: 'Menilova'), [$babysitter]],
			'e-mail of the author' => [new ChangeLogFilter(text: 'dana@'), [$babysitter]],
			'acronym of the author' => [new ChangeLogFilter(text: 'DM'), [$babysitter]],
			'together' => [
				new ChangeLogFilter($userId, $day->modify('-1 day'), $day, ChangeLogSection::BABYSITTER, ChangeLogAction::UPDATED, '777', 'Graz'),
				[$babysitter],
			],
			'nothing in common' => [new ChangeLogFilter(section: ChangeLogSection::SETTINGS, action: ChangeLogAction::DELETED), []],
		] as $name => [$filter, $expected]) {
			$this->assertFound($expected, $filter, $name);
		}

		$last = $this->query()->find(new ChangeLogFilter(), new PageRequest(99, 2));
		self::assertSame([$babysitter], array_column($last->items, 'id'), 'A page past the end shows the last one.');
		self::assertSame(3, $last->totalCount);
	}

	public function testRecordIsFoundByItsName(): void
	{
		$babysitterId = $this->createBabysitter();
		$familyId = TestDatabase::createFamily([
			FamilyTableMap::COL_NAME => 'Mária',
			FamilyTableMap::COL_SURNAME => 'Rodinová',
			FamilyTableMap::COL_CLIENT_NUMBER => 'F-1',
		]);
		$partnerId = TestDatabase::createPartner([PartnerTableMap::COL_NAME => 'Partner Juh']);
		$agencyId = TestDatabase::createAgency([AgencyTableMap::COL_NAME => 'Agentúra Sever']);
		$turnusId = TestDatabase::createTurnus([
			TurnusTableMap::COL_FAMILY_ID => $familyId,
			TurnusTableMap::COL_BABYSITTER_ID => $babysitterId,
			TurnusTableMap::COL_INVOICE_NUMBER => 'FA-55',
			TurnusTableMap::COL_PREINVOICE_NUMBER => 'ZF-66',
		]);

		$people = [FamilyProposalTableMap::COL_FAMILY_ID => $familyId, FamilyProposalTableMap::COL_BABYSITTER_ID => $babysitterId];
		$changes = [];
		foreach ([
			'babysitter' => [OpatrovatelkaTableMap::TABLE_NAME, $babysitterId],
			'disease' => [BabysitterDiseaseTableMap::TABLE_NAME, $babysitterId],
			'qualification' => [BabysitterQualificationTableMap::TABLE_NAME, $babysitterId],
			'position' => [BabysitterPositionPreferenceTableMap::TABLE_NAME, $babysitterId],
			'family' => [FamilyTableMap::TABLE_NAME, $familyId],
			'partner' => [PartnerTableMap::TABLE_NAME, $partnerId],
			'agency' => [AgencyTableMap::TABLE_NAME, $agencyId],
			'turnus' => [TurnusTableMap::TABLE_NAME, $turnusId],
			'proposal' => [FamilyProposalTableMap::TABLE_NAME, TestDatabase::insert(FamilyProposalTableMap::TABLE_NAME, $people)],
			'todo' => [TodoClientTableMap::TABLE_NAME, TestDatabase::insert(TodoClientTableMap::TABLE_NAME, $people + [TodoClientTableMap::COL_TITLE => 'Zavolať'])],
			'country' => [CountryTableMap::TABLE_NAME, TestDatabase::createCountry([CountryTableMap::COL_NAME => 'Nemecko', CountryTableMap::COL_GERMAN => 'Deutschland'])],
			'translation' => [TranslateTableMap::TABLE_NAME, TestDatabase::insert(TranslateTableMap::TABLE_NAME, [TranslateTableMap::COL_SLOVAK => 'Áno', TranslateTableMap::COL_GERMAN => 'Jawohl'])],
			'user' => [UserTableMap::TABLE_NAME, TestDatabase::createUser([UserTableMap::COL_NAME => 'Jana', UserTableMap::COL_SECOND_NAME => 'Spravna', UserTableMap::COL_EMAIL => 'jana@example.test', UserTableMap::COL_ACRONYM => 'JSX'])],
			'babysitter document' => [FileTableMap::TABLE_NAME, $this->createFile('babysitters/' . $babysitterId)],
			'order' => [FileTableMap::TABLE_NAME, $this->createFile('families-orders/' . $familyId)],
			'contract' => [FileTableMap::TABLE_NAME, $this->createFile('families-contracts/' . $familyId)],
			'partner document' => [FileTableMap::TABLE_NAME, $this->createFile('partners/' . $partnerId)],
			'agency document' => [FileTableMap::TABLE_NAME, $this->createFile('agencies/' . $agencyId)],
			'turnus document' => [FileTableMap::TABLE_NAME, $this->createFile('turnus/' . $turnusId)],
			'lost document' => [FileTableMap::TABLE_NAME, $this->createFile('elsewhere/' . $babysitterId, 'stratený.pdf')],
		] as $name => [$table, $id]) {
			$changes[$name] = TestDatabase::createChangeLog([
				ChangeLogTableMap::COL_CONTEXT => 'x',
				ChangeLogTableMap::COL_ENTITY_TABLE => $table,
				ChangeLogTableMap::COL_ENTITY_ID => $id,
			]);
		}

		$ofBabysitter = ['babysitter', 'disease', 'qualification', 'position', 'turnus', 'proposal', 'todo', 'babysitter document', 'turnus document'];
		$ofFamily = ['family', 'turnus', 'proposal', 'todo', 'order', 'contract', 'turnus document'];
		foreach ([
			['Nová Eva', $ofBabysitter],
			['eva nova b-1', $ofBabysitter],
			['Rodinová Mária', $ofFamily],
			['Mária Rodinová F-1', $ofFamily],
			['Rodinová Mária F-1 Nová', ['turnus', 'proposal', 'todo', 'turnus document']],
			['Partner Juh', ['partner', 'partner document']],
			['agentura sever', ['agency', 'agency document']],
			['FA-55', ['turnus']],
			['ZF-66', ['turnus']],
			['Zavolať Mária', ['todo']],
			['Nemecko Deutsch', ['country']],
			['Áno Jawohl', ['translation']],
			['Spravna Jana jana@', ['user']],
			['Jana Spravna jana@example.test JSX', ['user']],
			['zmluva.pdf', ['babysitter document', 'order', 'contract', 'partner document', 'agency document', 'turnus document']],
			['stratený', ['lost document']],
			['nič také', []],
		] as [$text, $expected]) {
			$this->assertFound(
				array_reverse(array_values(array_intersect_key($changes, array_flip($expected)))),
				new ChangeLogFilter(entity: $text),
				$text,
			);
		}
	}

	/** The filter in SQL and the badge of the row in PHP follow the same rule. */
	public function testActionFilterAgreesWithTheActionOfTheRow(): void
	{
		foreach ([null, '{}', '{"action":""}', '{"action":"updated"}', '{"action":"created"}', '{"action":"uploaded"}', '{"action":"added"}', '{"action":"deleted"}', '{"action":"removed"}'] as $metadata) {
			foreach ([[null, 'a'], ['a', null], ['a', 'b'], ['', 'a'], ['a', '']] as [$old, $new]) {
				TestDatabase::createChangeLog([
					ChangeLogTableMap::COL_OLD_VALUE_LABEL => $old,
					ChangeLogTableMap::COL_NEW_VALUE_LABEL => $new,
					ChangeLogTableMap::COL_METADATA => $metadata,
				]);
			}
		}

		$all = $this->query()->find(new ChangeLogFilter(), new PageRequest(1, 100))->items;
		self::assertCount(45, $all);
		foreach (ChangeLogAction::cases() as $action) {
			$found = $this->query()->find(new ChangeLogFilter(action: $action), new PageRequest(1, 100))->items;
			self::assertNotSame([], $found);
			foreach ($found as $row) {
				self::assertSame($action, $row->action);
			}
		}
	}

	public function testNumberOfQueriesDoesNotDependOnTheRows(): void
	{
		$tables = [
			OpatrovatelkaTableMap::TABLE_NAME, BabysitterDiseaseTableMap::TABLE_NAME, FamilyTableMap::TABLE_NAME, TurnusTableMap::TABLE_NAME,
			FamilyProposalTableMap::TABLE_NAME, TodoClientTableMap::TABLE_NAME, MissingRegistryTableMap::TABLE_NAME, PartnerTableMap::TABLE_NAME,
			AgencyTableMap::TABLE_NAME, UserTableMap::TABLE_NAME, CountryTableMap::TABLE_NAME, TranslateTableMap::TABLE_NAME,
		];
		$changes = [];
		foreach (range(1, 5) as $id) {
			$people = [FamilyProposalTableMap::COL_FAMILY_ID => $id, FamilyProposalTableMap::COL_BABYSITTER_ID => $id];
			TestDatabase::createBabysitter();
			TestDatabase::createFamily();
			TestDatabase::createTurnus($people);
			TestDatabase::insert(FamilyProposalTableMap::TABLE_NAME, $people);
			TestDatabase::insert(TodoClientTableMap::TABLE_NAME, $people + [TodoClientTableMap::COL_TITLE => 'Úloha']);
			TestDatabase::insert(MissingRegistryTableMap::TABLE_NAME, [MissingRegistryTableMap::COL_USER_ID => $id]);
			TestDatabase::createPartner();
			TestDatabase::createAgency();
			TestDatabase::createUser([UserTableMap::COL_EMAIL => "user$id@example.test"]);
			TestDatabase::insert(TranslateTableMap::TABLE_NAME, [TranslateTableMap::COL_SLOVAK => 'Áno']);
			foreach (['babysitters', 'families-orders', 'partners', 'agencies', 'turnus'] as $directory) {
				$changes[] = [FileTableMap::TABLE_NAME, $this->createFile($directory . '/' . $id)];
			}
			foreach ($tables as $table) {
				$changes[] = [$table, $id];
			}
		}
		$this->getDatabase()->table(ChangeLogTableMap::TABLE_NAME)->insert(array_map(static fn (array $change): array => [
			ChangeLogTableMap::COL_CONTEXT => 'x',
			ChangeLogTableMap::COL_ENTITY_TABLE => $change[0],
			ChangeLogTableMap::COL_ENTITY_ID => $change[1],
			ChangeLogTableMap::COL_FIELD_NAME => 'x',
			ChangeLogTableMap::COL_FIELD_LABEL => 'x',
		], $changes));

		// The oldest 17 changes contain every type once, the page of 50 almost three times.
		$onePerType = $this->countSelects(fn () => $this->query()->find(new ChangeLogFilter(), new PageRequest(5, 17)));
		$wholePage = $this->countSelects(function (): void {
			self::assertCount(50, $this->query()->find(new ChangeLogFilter(), new PageRequest(1, 50))->items);
		});

		self::assertSame(self::MaxQueries, $onePerType);
		self::assertSame(self::MaxQueries, $wholePage);
	}

	/**
	 * @param list<int> $expected IDs of the changes, the newest first
	 */
	private function assertFound(array $expected, ChangeLogFilter $filter, string $message): void
	{
		$result = $this->query()->find($filter, new PageRequest(1, 50));

		self::assertSame($expected, array_column($result->items, 'id'), $message);
		self::assertSame(count($expected), $result->totalCount, $message);
	}

	private function createBabysitter(): int
	{
		return TestDatabase::createBabysitter([
			OpatrovatelkaTableMap::COL_NAME => 'Eva',
			OpatrovatelkaTableMap::COL_SURNAME => 'Nová',
			OpatrovatelkaTableMap::COL_CLIENT_NUMBER => 'B-1',
		]);
	}

	private function createFile(string $dir, string $name = 'zmluva.pdf'): int
	{
		return TestDatabase::createFile([FileTableMap::COL_DIR => $dir, FileTableMap::COL_NAME => $name]);
	}

	private function query(): ChangeLogQuery
	{
		return $this->getContainer()->getByType(ChangeLogQuery::class);
	}
}
