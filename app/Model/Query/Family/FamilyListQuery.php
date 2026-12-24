<?php declare(strict_types=1);

namespace App\Model\Query\Family;

use App\Model\DTO\Company\RelatedPersonRow;
use App\Model\DTO\Family\FamilyLastRow;
use App\Model\DTO\Family\FamilyListRow;
use App\Model\Enum\Family\FamilyType;
use App\Model\Enum\Turnus\TurnusStatus;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Query\SqlConditions;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\TurnusTableMap;
use App\Model\Table\UserTableMap;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class FamilyListQuery
{
	/** Columns of RelatedPersonRow. */
	private const string RELATED_COLUMNS = '
					f.' . FamilyTableMap::COL_ID . ' AS id,
					f.' . FamilyTableMap::COL_NAME . ' AS name,
					f.' . FamilyTableMap::COL_SURNAME . ' AS surname,
					f.' . FamilyTableMap::COL_STATE . ' AS country_id,
					c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
					f.' . FamilyTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusFamilyTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusFamilyTableMap::COL_COLOR . ' AS status_color';

	private const string RELATED_JOINS = '
				LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATE . '
				LEFT JOIN ' . StatusFamilyTableMap::TABLE_NAME . ' s ON s.' . StatusFamilyTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATUS;

	public function __construct(
		private Explorer $database,
	) {
	}

	/**
	 * Families or projects, the newest first; deleted ones are left out. A page past the end shows the last one.
	 *
	 * @return PagedResult<FamilyListRow>
	 */
	public function find(FamilyListFilter $filter, PageRequest $page): PagedResult
	{
		$where = $this->createConditions($filter)->toLiteral();
		$totalCount = (int) $this->database
			->query('SELECT COUNT(*) FROM ' . FamilyTableMap::TABLE_NAME . ' f WHERE ?', $where)
			->fetchField();

		$rows = $this->database->query(
			'SELECT
				f.' . FamilyTableMap::COL_ID . ' AS id,
				f.' . FamilyTableMap::COL_CLIENT_NUMBER . ' AS client_number,
				f.' . FamilyTableMap::COL_NAME . ' AS name,
				f.' . FamilyTableMap::COL_SURNAME . ' AS surname,
				f.' . FamilyTableMap::COL_STATE . ' AS country_id,
				c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
				f.' . FamilyTableMap::COL_PERSON_EMAIL . ' AS person_email,
				f.' . FamilyTableMap::COL_PARTNER_ID . ' AS partner_id,
				p.' . PartnerTableMap::COL_NAME . ' AS partner_name,
				f.' . FamilyTableMap::COL_USER_ID . ' AS user_id,
				u.' . UserTableMap::COL_ACRONYM . ' AS user_acronym,
				u.' . UserTableMap::COL_COLOR . ' AS user_color,
				f.' . FamilyTableMap::COL_STATUS . ' AS status_id,
				s.' . StatusFamilyTableMap::COL_STATUS . ' AS status_label,
				s.' . StatusFamilyTableMap::COL_COLOR . ' AS status_color
			FROM ' . FamilyTableMap::TABLE_NAME . ' f
			LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATE . '
			LEFT JOIN ' . PartnerTableMap::TABLE_NAME . ' p ON p.' . PartnerTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_PARTNER_ID . '
			LEFT JOIN ' . UserTableMap::TABLE_NAME . ' u ON u.' . UserTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_USER_ID . '
			LEFT JOIN ' . StatusFamilyTableMap::TABLE_NAME . ' s ON s.' . StatusFamilyTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATUS . '
			WHERE ?
			ORDER BY f.' . FamilyTableMap::COL_ID . ' DESC
			LIMIT ? OFFSET ?',
			$where,
			$page->itemsPerPage,
			$page->getOffset($totalCount),
		)->fetchAll();

		return new PagedResult(array_map($this->createRow(...), $rows), $totalCount);
	}

	/**
	 * Cities offered in the filter of the list, without the cities of deleted families.
	 *
	 * @return list<string>
	 */
	public function findCities(FamilyType $type): array
	{
		return array_map(
			static fn (Row $row): string => (string) $row->city,
			$this->database->query(
				'SELECT DISTINCT f.' . FamilyTableMap::COL_CITY . ' AS city
				FROM ' . FamilyTableMap::TABLE_NAME . ' f
				WHERE f.' . FamilyTableMap::COL_TYPE . ' = ?
					AND f.' . FamilyTableMap::COL_DELETED . ' = 0
					AND f.' . FamilyTableMap::COL_CITY . " <> ''
				ORDER BY f." . FamilyTableMap::COL_CITY . ' ASC',
				$type->value,
			)->fetchAll(),
		);
	}

	/**
	 * The newest families or projects, deleted ones are left out.
	 *
	 * @return list<FamilyLastRow>
	 */
	public function findLast(FamilyType $type, int $limit): array
	{
		return array_map(
			static fn (Row $row): FamilyLastRow => new FamilyLastRow(
				id: (int) $row->id,
				name: (string) $row->name,
				surname: (string) $row->surname,
				statusId: (int) $row->status_id,
				statusLabel: (string) $row->status_label,
				statusColor: (string) $row->status_color,
			),
			$this->database->query(
				'SELECT
					f.' . FamilyTableMap::COL_ID . ' AS id,
					f.' . FamilyTableMap::COL_NAME . ' AS name,
					f.' . FamilyTableMap::COL_SURNAME . ' AS surname,
					f.' . FamilyTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusFamilyTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusFamilyTableMap::COL_COLOR . ' AS status_color
				FROM ' . FamilyTableMap::TABLE_NAME . ' f
				LEFT JOIN ' . StatusFamilyTableMap::TABLE_NAME . ' s ON s.' . StatusFamilyTableMap::COL_ID . ' = f.' . FamilyTableMap::COL_STATUS . '
				WHERE f.' . FamilyTableMap::COL_TYPE . ' = ?
					AND f.' . FamilyTableMap::COL_DELETED . ' = 0
				ORDER BY f.' . FamilyTableMap::COL_ID . ' DESC
				LIMIT ?',
				$type->value,
				$limit,
			)->fetchAll(),
		);
	}

	/**
	 * Families and projects of the partner sorted by name, deleted ones are left out.
	 *
	 * @return list<RelatedPersonRow>
	 */
	public function findForPartner(int $partnerId): array
	{
		return array_map(
			$this->createRelatedRow(...),
			$this->database->query(
				'SELECT' . self::RELATED_COLUMNS . '
				FROM ' . FamilyTableMap::TABLE_NAME . ' f' . self::RELATED_JOINS . '
				WHERE f.' . FamilyTableMap::COL_PARTNER_ID . ' = ?
					AND f.' . FamilyTableMap::COL_DELETED . ' = 0
				ORDER BY f.' . FamilyTableMap::COL_NAME . ' ASC',
				$partnerId,
			)->fetchAll(),
		);
	}

	/**
	 * Families the agency has a turnus with, each once, sorted by surname.
	 * A deleted turnus or family and a cancelled turnus do not count.
	 *
	 * @return list<RelatedPersonRow>
	 */
	public function findForAgency(int $agencyId): array
	{
		return array_map(
			$this->createRelatedRow(...),
			$this->database->query(
				'SELECT DISTINCT' . self::RELATED_COLUMNS . '
				FROM ' . FamilyTableMap::TABLE_NAME . ' f
				INNER JOIN ' . TurnusTableMap::TABLE_NAME . ' t ON t.' . TurnusTableMap::COL_FAMILY_ID . ' = f.' . FamilyTableMap::COL_ID . self::RELATED_JOINS . '
				WHERE t.' . TurnusTableMap::COL_AGENCY_ID . ' = ?
					AND t.' . TurnusTableMap::COL_STATUS . ' < ?
					AND t.' . TurnusTableMap::COL_DELETED . ' = 0
					AND f.' . FamilyTableMap::COL_DELETED . ' = 0
				ORDER BY f.' . FamilyTableMap::COL_SURNAME . ' ASC',
				$agencyId,
				TurnusStatus::STORNO,
			)->fetchAll(),
		);
	}

	private function createConditions(FamilyListFilter $filter): SqlConditions
	{
		return (new SqlConditions())
			->add('f.' . FamilyTableMap::COL_TYPE . ' = ?', $filter->type->value)
			->add('f.' . FamilyTableMap::COL_DELETED . ' = 0')
			->equalIfSet('f.' . FamilyTableMap::COL_STATE, $filter->countryId)
			->equalIfSet('f.' . FamilyTableMap::COL_STATUS, $filter->statusId)
			->equalIfSet('f.' . FamilyTableMap::COL_PARTNER_ID, $filter->partnerId)
			->startsWithIfSet('f.' . FamilyTableMap::COL_SURNAME, $filter->firstLetter)
			->equalIfSet('f.' . FamilyTableMap::COL_CITY, $filter->city)
			->equalIfSet('f.' . FamilyTableMap::COL_USER_ID, $filter->userId);
	}

	private function createRow(Row $row): FamilyListRow
	{
		return new FamilyListRow(
			id: (int) $row->id,
			clientNumber: (string) $row->client_number,
			name: (string) $row->name,
			surname: (string) $row->surname,
			countryId: (int) $row->country_id,
			countryImage: (string) $row->country_image,
			personEmail: (string) $row->person_email,
			partnerId: (int) $row->partner_id,
			partnerName: (string) $row->partner_name,
			userId: (int) $row->user_id,
			userAcronym: (string) $row->user_acronym,
			userColor: (string) $row->user_color,
			statusId: (int) $row->status_id,
			statusLabel: (string) $row->status_label,
			statusColor: (string) $row->status_color,
		);
	}

	private function createRelatedRow(Row $row): RelatedPersonRow
	{
		return new RelatedPersonRow(
			id: (int) $row->id,
			name: (string) $row->name,
			surname: (string) $row->surname,
			countryId: (int) $row->country_id,
			countryImage: (string) $row->country_image,
			statusId: (int) $row->status_id,
			statusLabel: (string) $row->status_label,
			statusColor: (string) $row->status_color,
		);
	}
}
