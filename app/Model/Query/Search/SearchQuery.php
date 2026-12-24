<?php declare(strict_types=1);

namespace App\Model\Query\Search;

use App\Model\DTO\Company\CompanyListRow;
use App\Model\DTO\Search\BabysitterSearchRow;
use App\Model\DTO\Search\FamilySearchRow;
use App\Model\Enum\Company\CompanyType;
use App\Model\Enum\Search\SearchType;
use App\Model\Query\Company\CompanyListQuery;
use App\Model\Query\SqlConditions;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\PohlavieTableMap;
use App\Model\Table\StatusBabysitterTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\UserTableMap;
use App\Model\Utils\Date\DateService;
use Nette\Database\Explorer;
use Nette\Database\Row;

/**
 * Search of the page header. Deleted and inactive records are never found.
 *
 * The caller checks that the user may open the module of the type.
 */
final readonly class SearchQuery
{
	private const int MIN_TERM_LENGTH = 3;

	public function __construct(
		private Explorer $database,
		private DateService $dateService,
		private CompanyListQuery $companyListQuery,
	) {
	}

	/**
	 * @return list<BabysitterSearchRow>|list<FamilySearchRow>|list<CompanyListRow> nothing for a term that is too short
	 */
	public function find(SearchType $type, string $term): array
	{
		$term = trim($term);
		if (mb_strlen($term) < self::MIN_TERM_LENGTH) {
			return [];
		}

		// A typed "%" or "_" is searched for as it is.
		$term = addcslashes($term, '%_\\');

		return match ($type) {
			SearchType::BABYSITTER => $this->findBabysitters($term),
			SearchType::FAMILY => $this->findFamilies($term),
			SearchType::FAMILY_CONTACT => $this->findFamiliesByContact($term),
			SearchType::PARTNER => $this->companyListQuery->search(CompanyType::PARTNER, $term),
			SearchType::AGENCY => $this->companyListQuery->search(CompanyType::AGENCY, $term),
		};
	}

	/**
	 * @return list<BabysitterSearchRow>
	 */
	private function findBabysitters(string $term): array
	{
		$where = (new SqlConditions())
			->containsIfSet([
				'o.' . OpatrovatelkaTableMap::COL_NAME,
				'o.' . OpatrovatelkaTableMap::COL_SURNAME,
				'o.' . OpatrovatelkaTableMap::COL_CLIENT_NUMBER,
			], $term)
			->add('o.' . OpatrovatelkaTableMap::COL_ACTIVE . ' = 1');

		return array_map(
			fn (Row $row): BabysitterSearchRow => new BabysitterSearchRow(
				id: (int) $row->id,
				clientNumber: (string) $row->client_number,
				name: (string) $row->name,
				surname: (string) $row->surname,
				age: $this->dateService->computeAge($this->dateService->tryCreateFromDb((string) $row->birthday)),
				image: (string) $row->image,
				genderId: (int) $row->gender_id,
				genderLabel: (string) $row->gender_label,
				countryId: (int) $row->country_id,
				countryImage: (string) $row->country_image,
				agencyId: (int) $row->agency_id,
				agencyName: (string) $row->agency_name,
				statusId: (int) $row->status_id,
				statusLabel: (string) $row->status_label,
				statusColor: (string) $row->status_color,
			),
			$this->database->query(
				'SELECT
					o.' . OpatrovatelkaTableMap::COL_ID . ' AS id,
					o.' . OpatrovatelkaTableMap::COL_CLIENT_NUMBER . ' AS client_number,
					o.' . OpatrovatelkaTableMap::COL_NAME . ' AS name,
					o.' . OpatrovatelkaTableMap::COL_SURNAME . ' AS surname,
					o.' . OpatrovatelkaTableMap::COL_BIRTHDAY . ' AS birthday,
					o.' . OpatrovatelkaTableMap::COL_IMAGE . ' AS image,
					o.' . OpatrovatelkaTableMap::COL_POHLAVIE . ' AS gender_id,
					g.' . PohlavieTableMap::COL_POHLAVIE . ' AS gender_label,
					o.' . OpatrovatelkaTableMap::COL_COUNTRY . ' AS country_id,
					c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
					o.' . OpatrovatelkaTableMap::COL_AGENCY_ID . ' AS agency_id,
					a.' . AgencyTableMap::COL_NAME . ' AS agency_name,
					o.' . OpatrovatelkaTableMap::COL_STATUS . ' AS status_id,
					s.' . StatusBabysitterTableMap::COL_STATUS . ' AS status_label,
					s.' . StatusBabysitterTableMap::COL_COLOR . ' AS status_color
				FROM ' . OpatrovatelkaTableMap::TABLE_NAME . ' o
				LEFT JOIN ' . PohlavieTableMap::TABLE_NAME . ' g ON g.' . PohlavieTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_POHLAVIE . '
				LEFT JOIN ' . CountryTableMap::TABLE_NAME . ' c ON c.' . CountryTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_COUNTRY . '
				LEFT JOIN ' . AgencyTableMap::TABLE_NAME . ' a ON a.' . AgencyTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_AGENCY_ID . '
				LEFT JOIN ' . StatusBabysitterTableMap::TABLE_NAME . ' s ON s.' . StatusBabysitterTableMap::COL_ID . ' = o.' . OpatrovatelkaTableMap::COL_STATUS . '
				WHERE ?
				ORDER BY o.' . OpatrovatelkaTableMap::COL_NAME . ' ASC',
				$where->toLiteral(),
			)->fetchAll(),
		);
	}

	/**
	 * @return list<FamilySearchRow>
	 */
	private function findFamilies(string $term): array
	{
		return $this->fetchFamilies(
			(new SqlConditions())->containsIfSet([
				'f.' . FamilyTableMap::COL_SURNAME,
				'f.' . FamilyTableMap::COL_NAME,
				'f.' . FamilyTableMap::COL_CLIENT_NUMBER,
			], $term),
			'f.' . FamilyTableMap::COL_SURNAME,
		);
	}

	/**
	 * @return list<FamilySearchRow>
	 */
	private function findFamiliesByContact(string $term): array
	{
		return $this->fetchFamilies(
			(new SqlConditions())->containsIfSet([
				'f.' . FamilyTableMap::COL_PERSON_NAME,
				'f.' . FamilyTableMap::COL_PERSON_SURNAME,
			], $term),
			'f.' . FamilyTableMap::COL_NAME,
		);
	}

	/**
	 * @param literal-string $orderColumn
	 * @return list<FamilySearchRow>
	 */
	private function fetchFamilies(SqlConditions $where, string $orderColumn): array
	{
		$where->add('f.' . FamilyTableMap::COL_DELETED . ' = 0');

		return array_map(
			static fn (Row $row): FamilySearchRow => new FamilySearchRow(
				id: (int) $row->id,
				clientNumber: (string) $row->client_number,
				name: (string) $row->name,
				surname: (string) $row->surname,
				countryId: (int) $row->country_id,
				countryImage: (string) $row->country_image,
				personName: (string) $row->person_name,
				personSurname: (string) $row->person_surname,
				personEmail: (string) $row->person_email,
				partnerId: (int) $row->partner_id,
				partnerName: (string) $row->partner_name,
				userId: (int) $row->user_id,
				userAcronym: (string) $row->user_acronym,
				userColor: (string) $row->user_color,
				statusId: (int) $row->status_id,
				statusLabel: (string) $row->status_label,
				statusColor: (string) $row->status_color,
			),
			$this->database->query(
				'SELECT
					f.' . FamilyTableMap::COL_ID . ' AS id,
					f.' . FamilyTableMap::COL_CLIENT_NUMBER . ' AS client_number,
					f.' . FamilyTableMap::COL_NAME . ' AS name,
					f.' . FamilyTableMap::COL_SURNAME . ' AS surname,
					f.' . FamilyTableMap::COL_STATE . ' AS country_id,
					c.' . CountryTableMap::COL_IMAGE . ' AS country_image,
					f.' . FamilyTableMap::COL_PERSON_NAME . ' AS person_name,
					f.' . FamilyTableMap::COL_PERSON_SURNAME . ' AS person_surname,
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
				ORDER BY ' . $orderColumn . ' ASC',
				$where->toLiteral(),
			)->fetchAll(),
		);
	}
}
