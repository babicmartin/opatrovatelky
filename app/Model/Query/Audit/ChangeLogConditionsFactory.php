<?php declare(strict_types=1);

namespace App\Model\Query\Audit;

use App\Model\Enum\Audit\ChangeLogAction;
use App\Model\Enum\Audit\ChangeLogEntityType;
use App\Model\Enum\Audit\ChangeLogSection;
use App\Model\Query\SqlConditions;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\ChangeLogTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\FileTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\TodoClientTableMap;
use App\Model\Table\TranslateTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;

/**
 * Which changes the log shows. The table `sn_change_log` has the alias `l`, its author `u`.
 *
 * The tables differ in collation, so every searched text is converted to one.
 */
final readonly class ChangeLogConditionsFactory
{
	private const string LIKE = ' USING utf8mb4) COLLATE utf8mb4_general_ci LIKE CONVERT(? USING utf8mb4) COLLATE utf8mb4_general_ci';

	// Names of people are searched in both orders, "surname name" and "name surname".
	private const string FAMILY = 'f.' . FamilyTableMap::COL_SURNAME . ', f.' . FamilyTableMap::COL_NAME . ', f.' . FamilyTableMap::COL_CLIENT_NUMBER;
	private const string FAMILY_REVERSED = 'f.' . FamilyTableMap::COL_NAME . ', f.' . FamilyTableMap::COL_SURNAME . ', f.' . FamilyTableMap::COL_CLIENT_NUMBER;
	private const string BABYSITTER = 'o.' . OpatrovatelkaTableMap::COL_SURNAME . ', o.' . OpatrovatelkaTableMap::COL_NAME . ', o.' . OpatrovatelkaTableMap::COL_CLIENT_NUMBER;
	private const string BABYSITTER_REVERSED = 'o.' . OpatrovatelkaTableMap::COL_NAME . ', o.' . OpatrovatelkaTableMap::COL_SURNAME . ', o.' . OpatrovatelkaTableMap::COL_CLIENT_NUMBER;
	private const string TURNUS = 't.' . TurnusTableMap::COL_ID . ', t.' . TurnusTableMap::COL_INVOICE_NUMBER . ', t.' . TurnusTableMap::COL_PREINVOICE_NUMBER;

	/** ID of the owner at the end of the directory of a document, `babysitters/12`. */
	private const string DOCUMENT_OWNER_ID = 'CAST(SUBSTRING_INDEX(d.' . FileTableMap::COL_DIR . ", '/', -1) AS UNSIGNED)";

	public function create(ChangeLogFilter $filter): SqlConditions
	{
		$conditions = (new SqlConditions())
			->equalIfSet('l.' . ChangeLogTableMap::COL_USER_ID, $filter->userId)
			->betweenDaysIfSet('l.' . ChangeLogTableMap::COL_CREATED_AT, $filter->dateFrom, $filter->dateTo);

		if ($filter->section !== null) {
			$this->addSection($conditions, $filter->section);
		}
		if ($filter->action !== null) {
			$this->addAction($conditions, $filter->action);
		}
		if ($filter->entity !== null && $filter->entity !== '') {
			$this->addEntity($conditions, $filter->entity);
		}
		if ($filter->text !== null && $filter->text !== '') {
			$this->addText($conditions, $filter->text);
		}

		return $conditions;
	}

	private function addSection(SqlConditions $conditions, ChangeLogSection $section): void
	{
		$patterns = $section->contextPatterns();
		$conditions->add(
			'(' . implode(' OR ', array_fill(0, count($patterns), 'l.' . ChangeLogTableMap::COL_CONTEXT . ' LIKE ?')) . ')',
			...$patterns,
		);
	}

	/**
	 * Says the same as ChangeLogAction::resolve(), in SQL.
	 */
	private function addAction(SqlConditions $conditions, ChangeLogAction $action): void
	{
		$recorded = 'JSON_UNQUOTE(JSON_EXTRACT(l.' . ChangeLogTableMap::COL_METADATA . ", '$.action'))";
		$hasOldValue = '(l.' . ChangeLogTableMap::COL_OLD_VALUE_ID . " <> '' OR l." . ChangeLogTableMap::COL_OLD_VALUE_LABEL . " <> '')";
		$hasNewValue = '(l.' . ChangeLogTableMap::COL_NEW_VALUE_ID . " <> '' OR l." . ChangeLogTableMap::COL_NEW_VALUE_LABEL . " <> '')";

		$conditions->add(match ($action) {
			ChangeLogAction::CREATED => "($recorded IN ('uploaded', 'created', 'added') OR ($recorded IS NULL AND $hasOldValue IS NOT TRUE AND $hasNewValue))",
			ChangeLogAction::UPDATED => "($recorded = 'updated' OR (($recorded IS NULL OR $recorded = '') AND $hasOldValue AND $hasNewValue))",
			ChangeLogAction::DELETED => "($recorded IN ('deleted', 'removed') OR ($recorded IS NULL AND $hasOldValue AND $hasNewValue IS NOT TRUE))",
		});
	}

	private function addText(SqlConditions $conditions, string $text): void
	{
		$expressions = [
			'l.' . ChangeLogTableMap::COL_CONTEXT,
			'l.' . ChangeLogTableMap::COL_ENTITY_TABLE,
			'CAST(l.' . ChangeLogTableMap::COL_ENTITY_ID . ' AS CHAR)',
			'l.' . ChangeLogTableMap::COL_FIELD_NAME,
			'l.' . ChangeLogTableMap::COL_FIELD_LABEL,
			'l.' . ChangeLogTableMap::COL_OLD_VALUE_LABEL,
			'l.' . ChangeLogTableMap::COL_NEW_VALUE_LABEL,
			'CAST(l.' . ChangeLogTableMap::COL_METADATA . ' AS CHAR)',
			'u.' . UserTableMap::COL_NAME,
			'u.' . UserTableMap::COL_SECOND_NAME,
			'u.' . UserTableMap::COL_EMAIL,
			'u.' . UserTableMap::COL_ACRONYM,
		];
		$conditions->add($this->containsAny($expressions), ...array_fill(0, count($expressions), '%' . $text . '%'));
	}

	/**
	 * Part of the ID, or of what the record is called.
	 */
	private function addEntity(SqlConditions $conditions, string $text): void
	{
		$like = '%' . $text . '%';
		$entityId = 'l.' . ChangeLogTableMap::COL_ENTITY_ID;
		$found = [$this->containsAny(['CAST(' . $entityId . ' AS CHAR)'])];
		$params = [$like];

		foreach ($this->getSearchedRecords() as [$type, $from, $id, $expressions]) {
			$found[] = 'EXISTS (
				SELECT 1
				FROM ' . $from . '
				WHERE l.' . ChangeLogTableMap::COL_ENTITY_TABLE . ' IN (?)
					AND ' . $id . ' = ' . $entityId . '
					AND ' . $this->containsAny($expressions) . '
			)';
			$params = [...$params, $type->tables(), ...array_fill(0, count($expressions), $like)];
		}

		$conditions->add('(' . implode(' OR ', $found) . ')', ...$params);
	}

	/**
	 * @return list<array{ChangeLogEntityType, literal-string, literal-string, non-empty-list<literal-string>}>
	 *     type, tables with aliases, ID of the record, searched expressions
	 */
	private function getSearchedRecords(): array
	{
		$families = FamilyTableMap::TABLE_NAME . ' f';
		$babysitters = OpatrovatelkaTableMap::TABLE_NAME . ' o';
		$familyId = 'f.' . FamilyTableMap::COL_ID;
		$babysitterId = 'o.' . OpatrovatelkaTableMap::COL_ID;
		$dir = 'd.' . FileTableMap::COL_DIR;

		return [
			[ChangeLogEntityType::BABYSITTER, $babysitters, $babysitterId, [
				$this->join(self::BABYSITTER),
				$this->join(self::BABYSITTER_REVERSED),
			]],
			[ChangeLogEntityType::FAMILY, $families, $familyId, [
				$this->join(self::FAMILY),
				$this->join(self::FAMILY_REVERSED),
			]],
			[ChangeLogEntityType::PARTNER, PartnerTableMap::TABLE_NAME . ' p', 'p.' . PartnerTableMap::COL_ID, ['p.' . PartnerTableMap::COL_NAME]],
			[ChangeLogEntityType::AGENCY, AgencyTableMap::TABLE_NAME . ' a', 'a.' . AgencyTableMap::COL_ID, ['a.' . AgencyTableMap::COL_NAME]],
			[ChangeLogEntityType::COUNTRY, CountryTableMap::TABLE_NAME . ' c', 'c.' . CountryTableMap::COL_ID, [
				$this->join('c.' . CountryTableMap::COL_NAME . ', c.' . CountryTableMap::COL_GERMAN),
			]],
			[ChangeLogEntityType::TRANSLATION, TranslateTableMap::TABLE_NAME . ' w', 'w.' . TranslateTableMap::COL_ID, [
				$this->join('w.' . TranslateTableMap::COL_SLOVAK . ', w.' . TranslateTableMap::COL_GERMAN),
			]],
			[ChangeLogEntityType::USER, UserTableMap::TABLE_NAME . ' e', 'e.' . UserTableMap::COL_ID, [
				$this->join('e.' . UserTableMap::COL_SECOND_NAME . ', e.' . UserTableMap::COL_NAME . ', e.' . UserTableMap::COL_EMAIL . ', e.' . UserTableMap::COL_ACRONYM),
				$this->join('e.' . UserTableMap::COL_NAME . ', e.' . UserTableMap::COL_SECOND_NAME . ', e.' . UserTableMap::COL_EMAIL . ', e.' . UserTableMap::COL_ACRONYM),
			]],
			[
				ChangeLogEntityType::TURNUS,
				TurnusTableMap::TABLE_NAME . ' t
				LEFT JOIN ' . $families . ' ON ' . $familyId . ' = t.' . TurnusTableMap::COL_FAMILY_ID . '
				LEFT JOIN ' . $babysitters . ' ON ' . $babysitterId . ' = t.' . TurnusTableMap::COL_BABYSITTER_ID,
				't.' . TurnusTableMap::COL_ID,
				[
					$this->join(self::TURNUS . ', ' . self::FAMILY . ', ' . self::BABYSITTER),
					$this->join(self::TURNUS . ', ' . self::FAMILY_REVERSED . ', ' . self::BABYSITTER_REVERSED),
				],
			],
			[
				ChangeLogEntityType::PROPOSAL,
				FamilyProposalTableMap::TABLE_NAME . ' n
				LEFT JOIN ' . $families . ' ON ' . $familyId . ' = n.' . FamilyProposalTableMap::COL_FAMILY_ID . '
				LEFT JOIN ' . $babysitters . ' ON ' . $babysitterId . ' = n.' . FamilyProposalTableMap::COL_BABYSITTER_ID,
				'n.' . FamilyProposalTableMap::COL_ID,
				[
					$this->join(self::FAMILY . ', ' . self::BABYSITTER),
					$this->join(self::FAMILY_REVERSED . ', ' . self::BABYSITTER_REVERSED),
				],
			],
			[
				ChangeLogEntityType::TODO,
				TodoClientTableMap::TABLE_NAME . ' q
				LEFT JOIN ' . $families . ' ON ' . $familyId . ' = q.' . TodoClientTableMap::COL_FAMILY_ID . '
				LEFT JOIN ' . $babysitters . ' ON ' . $babysitterId . ' = q.' . TodoClientTableMap::COL_BABYSITTER_ID,
				'q.' . TodoClientTableMap::COL_ID,
				[
					$this->join('q.' . TodoClientTableMap::COL_TITLE . ', ' . self::FAMILY . ', ' . self::BABYSITTER),
					$this->join('q.' . TodoClientTableMap::COL_TITLE . ', ' . self::FAMILY_REVERSED . ', ' . self::BABYSITTER_REVERSED),
				],
			],
			// A document is found by its owner too; the owner of a turnus document is the family and the babysitter of the turnus.
			[
				ChangeLogEntityType::DOCUMENT,
				FileTableMap::TABLE_NAME . ' d
				LEFT JOIN ' . PartnerTableMap::TABLE_NAME . ' p ON ' . $dir . " LIKE 'partners/%' AND p." . PartnerTableMap::COL_ID . ' = ' . self::DOCUMENT_OWNER_ID . '
				LEFT JOIN ' . AgencyTableMap::TABLE_NAME . ' a ON ' . $dir . " LIKE 'agencies/%' AND a." . AgencyTableMap::COL_ID . ' = ' . self::DOCUMENT_OWNER_ID . '
				LEFT JOIN ' . TurnusTableMap::TABLE_NAME . ' t ON ' . $dir . " LIKE 'turnus/%' AND t." . TurnusTableMap::COL_ID . ' = ' . self::DOCUMENT_OWNER_ID . '
				LEFT JOIN ' . $families . ' ON ' . $familyId . ' = IF(' . $dir . " LIKE 'families-orders/%' OR " . $dir . " LIKE 'families-contracts/%', " . self::DOCUMENT_OWNER_ID . ', t.' . TurnusTableMap::COL_FAMILY_ID . ')
				LEFT JOIN ' . $babysitters . ' ON ' . $babysitterId . ' = IF(' . $dir . " LIKE 'babysitters/%', " . self::DOCUMENT_OWNER_ID . ', t.' . TurnusTableMap::COL_BABYSITTER_ID . ')',
				'd.' . FileTableMap::COL_ID,
				[
					$this->join('d.' . FileTableMap::COL_NAME . ', p.' . PartnerTableMap::COL_NAME . ', a.' . AgencyTableMap::COL_NAME . ', t.' . TurnusTableMap::COL_ID . ', ' . self::FAMILY . ', ' . self::BABYSITTER),
					$this->join('d.' . FileTableMap::COL_NAME . ', p.' . PartnerTableMap::COL_NAME . ', a.' . AgencyTableMap::COL_NAME . ', t.' . TurnusTableMap::COL_ID . ', ' . self::FAMILY_REVERSED . ', ' . self::BABYSITTER_REVERSED),
				],
			],
		];
	}

	/**
	 * @param literal-string $columns
	 * @return literal-string
	 */
	private function join(string $columns): string
	{
		return "CONCAT_WS(' ', " . $columns . ')';
	}

	/**
	 * @param non-empty-list<literal-string> $expressions
	 * @return literal-string one placeholder for each expression
	 */
	private function containsAny(array $expressions): string
	{
		return '(' . implode(' OR ', array_map(static fn (string $expression): string => 'CONVERT(' . $expression . self::LIKE, $expressions)) . ')';
	}
}
