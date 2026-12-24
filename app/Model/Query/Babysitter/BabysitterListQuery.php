<?php declare(strict_types=1);

namespace App\Model\Query\Babysitter;

use App\Model\DTO\Babysitter\BabysitterListRow;
use App\Model\DTO\Company\RelatedPersonRow;
use App\Model\Query\PagedResult;
use App\Model\Query\PageRequest;
use App\Model\Query\SqlConditions;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PohlavieTableMap;
use App\Model\Table\StatusBabysitterTableMap;
use App\Model\Utils\Date\DateService;
use DateTimeImmutable;
use Nette\Database\Explorer;
use Nette\Database\Row;

final readonly class BabysitterListQuery
{
	public function __construct(
		private Explorer $database,
		private DateService $dateService,
	) {
	}

	/**
	 * Babysitters or workers, the newest first; inactive ones are left out. A page past the end shows the last one.
	 *
	 * @return PagedResult<BabysitterListRow>
	 */
	public function find(BabysitterListFilter $filter, PageRequest $page): PagedResult
	{
		$where = $this->createConditions($filter)->toLiteral();
		$totalCount = (int) $this->database
			->query('SELECT COUNT(*) FROM ' . OpatrovatelkaTableMap::TABLE_NAME . ' o WHERE ?', $where)
			->fetchField();

		$rows = $this->database->query(
			'SELECT
				o.' . OpatrovatelkaTableMap::COL_ID . ' AS id,
				o.' . OpatrovatelkaTableMap::COL_CLIENT_NUMBER . ' AS client_number,
				o.' . OpatrovatelkaTableMap::COL_NAME . ' AS name,
				o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS surname,
				o.' . OpatrovatelkaTableMap::COL_BIRTHDAY . ' AS birthday,
				o.' . OpatrovatelkaTableMap::COL_IMAGE . ' AS image,
				g.' . PohlavieTableMap::COL_POHLAVIE . ' AS gender_label,
				c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
				a.' . AgencyTableMap::COL_NAME . ' AS agency_name,
				s.' . StatusBabysitterTableMap::COL_STATUS . ' AS status_label,
				s.' . StatusBabysitterTableMap::COL_COLOR . ' AS status_color
			FROM ' . OpatrovatelkaTableMap::TABLE_NAME . ' o
			LEFT JOIN ' . PohlavieTableMap::TABLE_NAME . ' g ON g.' . PohlavieTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_POHLAVIE . '
			LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_COUNTRY . '
			LEFT JOIN ' . AgencyTableMap::TABLE_NAME . ' a ON a.' . AgencyTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_AGENCY_ID . '
			LEFT JOIN ' . StatusBabysitterTableMap::TABLE_NAME . ' s ON s.' . StatusBabysitterTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_STATUS . '
			WHERE ?
			ORDER BY o.' . OpatrovatelkaTableMap::COL_ID . ' DESC
			LIMIT ? OFFSET ?',
			$where,
			$page->itemsPerPage,
			$page->getOffset($totalCount),
		)->fetchAll();

		return new PagedResult(array_map($this->createRow(...), $rows), $totalCount);
	}

	/**
	 * Everyone the agency has, workers included, sorted by name.
	 *
	 * @return list<RelatedPersonRow>
	 */
	public function findForAgency(int $agencyId): array
	{
		return array_map(
			static fn (Row $row): RelatedPersonRow => new RelatedPersonRow(
				id: (int) $row->id,
				name: (string) $row->name,
				surname: (string) $row->surname,
				countryId: (int) $row->country_id,
				countryImage: (string) $row->country_image,
				statusId: (int) $row->status_id,
				statusLabel: (string) $row->status_label,
				statusColor: (string) $row->status_color,
			),
			$this->database->query(
				'SELECT
					o.' . OpatrovatelkaTableMap::COL_ID . ' AS id,
					o.' . OpatrovatelkaTableMap::COL_NAME . ' AS name,
					o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS surname,
					o.' . OpatrovatelkaTableMap::COL_COUNTRY . ' AS country_id,
					c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
					o.' . OpatrovatelkaTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusBabysitterTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusBabysitterTableMap::COL_COLOR . ' AS status_color
				FROM ' . OpatrovatelkaTableMap::TABLE_NAME . ' o
				LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_COUNTRY . '
				LEFT JOIN ' . StatusBabysitterTableMap::TABLE_NAME . ' s ON s.' . StatusBabysitterTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_STATUS . '
				WHERE o.' . OpatrovatelkaTableMap::COL_AGENCY_ID . ' = ?
				ORDER BY o.' . OpatrovatelkaTableMap::COL_NAME . ' ASC',
				$agencyId,
			)->fetchAll(),
		);
	}

	private function createConditions(BabysitterListFilter $filter): SqlConditions
	{
		return (new SqlConditions())
			->add('o.' . OpatrovatelkaTableMap::COL_TYPE . ' = ?', $filter->type->value)
			->add('o.' . OpatrovatelkaTableMap::COL_ACTIVE . ' = 1')
			->equalIfSet('o.' . OpatrovatelkaTableMap::COL_COUNTRY, $filter->countryId)
			->equalIfSet('o.' . OpatrovatelkaTableMap::COL_LANGUAGE_SKILLS, $filter->languageSkillId)
			->equalIfSet('o.' . OpatrovatelkaTableMap::COL_WORKING_STATUS, $filter->workingStatusId)
			->equalIfSet('o.' . OpatrovatelkaTableMap::COL_POHLAVIE, $filter->genderId)
			->equalIfSet('o.' . OpatrovatelkaTableMap::COL_DRIVING_LICENCE, $filter->drivingLicenceId)
			->equalIfSet('o.' . OpatrovatelkaTableMap::COL_SMOKER, $filter->smokerId)
			->equalIfSet('o.' . OpatrovatelkaTableMap::COL_AGENCY_ID, $filter->agencyId)
			->equalIfSet('o.' . OpatrovatelkaTableMap::COL_STATUS, $filter->statusId)
			->startsWithIfSet('o.' . OpatrovatelkaTableMap::COL_SURNAME, $filter->firstLetter);
	}

	private function createRow(Row $row): BabysitterListRow
	{
		return new BabysitterListRow(
			id: (int) $row->id,
			clientNumber: (string) $row->client_number,
			name: (string) $row->name,
			surname: (string) $row->surname,
			age: $this->computeAge($this->dateService->tryCreateFromDb((string) $row->birthday)),
			image: (string) $row->image,
			genderLabel: (string) $row->gender_label,
			countryImage: (string) $row->country_image,
			agencyName: (string) $row->agency_name,
			statusLabel: (string) $row->status_label,
			statusColor: (string) $row->status_color,
		);
	}

	private function computeAge(?DateTimeImmutable $birthday): ?int
	{
		return $birthday?->diff(new DateTimeImmutable('today'))->y;
	}
}
