<?php declare(strict_types=1);

namespace App\Model\Enum\Audit;

use App\Model\Table\AgencyTableMap;
use App\Model\Table\BabysitterDiseaseTableMap;
use App\Model\Table\BabysitterPositionPreferenceTableMap;
use App\Model\Table\BabysitterQualificationTableMap;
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

/**
 * Record a change in the log belongs to.
 */
enum ChangeLogEntityType: string
{
	case BABYSITTER = 'babysitter';
	case FAMILY = 'family';
	case TURNUS = 'turnus';
	case PROPOSAL = 'proposal';
	case TODO = 'todo';
	case MISSING_REGISTRY = 'missingRegistry';
	case PARTNER = 'partner';
	case AGENCY = 'agency';
	case USER = 'user';
	case COUNTRY = 'country';
	case TRANSLATION = 'translation';
	case DOCUMENT = 'document';

	/**
	 * Tables the log names for the record. A change in a list of the babysitter names the table of the list,
	 * but its ID is the ID of the babysitter.
	 *
	 * @return non-empty-list<string>
	 */
	public function tables(): array
	{
		return match ($this) {
			self::BABYSITTER => [
				OpatrovatelkaTableMap::TABLE_NAME,
				BabysitterDiseaseTableMap::TABLE_NAME,
				BabysitterQualificationTableMap::TABLE_NAME,
				BabysitterPositionPreferenceTableMap::TABLE_NAME,
			],
			self::FAMILY => [FamilyTableMap::TABLE_NAME],
			self::TURNUS => [TurnusTableMap::TABLE_NAME],
			self::PROPOSAL => [FamilyProposalTableMap::TABLE_NAME],
			self::TODO => [TodoClientTableMap::TABLE_NAME],
			self::MISSING_REGISTRY => [MissingRegistryTableMap::TABLE_NAME],
			self::PARTNER => [PartnerTableMap::TABLE_NAME],
			self::AGENCY => [AgencyTableMap::TABLE_NAME],
			self::USER => [UserTableMap::TABLE_NAME],
			self::COUNTRY => [CountryTableMap::TABLE_NAME],
			self::TRANSLATION => [TranslateTableMap::TABLE_NAME],
			self::DOCUMENT => [FileTableMap::TABLE_NAME],
		};
	}

	public static function fromTable(string $table): ?self
	{
		return array_find(self::cases(), static fn (self $type): bool => in_array($table, $type->tables(), true));
	}

	/**
	 * Owner of the documents in a directory, by the first part of its name (`babysitters/12`).
	 */
	public static function fromDocumentDirectory(string $directory): ?self
	{
		return match ($directory) {
			'babysitters' => self::BABYSITTER,
			'families-orders', 'families-contracts' => self::FAMILY,
			'partners' => self::PARTNER,
			'agencies' => self::AGENCY,
			'turnus' => self::TURNUS,
			default => null,
		};
	}
}
