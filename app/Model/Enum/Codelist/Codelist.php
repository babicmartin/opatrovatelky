<?php declare(strict_types=1);

namespace App\Model\Enum\Codelist;

use App\Model\Table\ActiveTableMap;
use App\Model\Table\AgencyTableMap;
use App\Model\Table\CountryTableMap;
use App\Model\Table\PartnerTableMap;
use App\Model\Table\PohlavieTableMap;
use App\Model\Table\SelectAccommodationTypeTableMap;
use App\Model\Table\SelectDiseaseTableMap;
use App\Model\Table\SelectDrivingLicenceTableMap;
use App\Model\Table\SelectEducationTableMap;
use App\Model\Table\SelectFamilyProjectTableMap;
use App\Model\Table\SelectLanguageTableMap;
use App\Model\Table\SelectPaymentPeriodTableMap;
use App\Model\Table\SelectSmokerTableMap;
use App\Model\Table\SelectWorkingStatusTableMap;
use App\Model\Table\SelectWorkPositionTableMap;
use App\Model\Table\SelectWorkRoleTableMap;
use App\Model\Table\SelectWorkStatusStaffTableMap;
use App\Model\Table\SelectYesNoTableMap;
use App\Model\Table\StatusBabysitterTableMap;
use App\Model\Table\StatusComplaintTableMap;
use App\Model\Table\StatusDocumentA1TableMap;
use App\Model\Table\StatusDocumentTableMap;
use App\Model\Table\StatusFamilyTableMap;
use App\Model\Table\StatusFaTableMap;
use App\Model\Table\StatusPartnerTableMap;
use App\Model\Table\StatusProposalTableMap;
use App\Model\Table\StatusTodoTableMap;
use App\Model\Table\StatusTurnusTableMap;

/**
 * Tables offered in a <select> as `id => label`. Every one of them has the primary key `id`.
 */
enum Codelist
{
	case ACCOMMODATION_TYPE;
	case AGENCY;
	case BABYSITTER_STATUS;
	case COMPLAINT_STATUS;
	case COUNTRY;
	case DISEASE;
	case DOCUMENT_A1_STATUS;
	case DOCUMENT_STATUS;
	case DRIVING_LICENCE;
	case EDUCATION;
	case FAMILY_STATUS;
	case FAMILY_TYPE;
	case GENDER;
	case INVOICE_STATUS;
	case LANGUAGE;
	case PARTNER;
	/** Status of a partner and of an agency, both use one table. */
	case PARTNER_STATUS;
	case PAYMENT_PERIOD;
	case PERSON_TYPE;
	case PROPOSAL_STATUS;
	case SMOKER;
	case TODO_STATUS;
	case TURNUS_STATUS;
	case USER_ACTIVITY;
	case WORK_POSITION;
	case WORK_STATUS_STAFF;
	case WORKING_STATUS;
	case YES_NO;

	/**
	 * @return literal-string
	 */
	public function getTable(): string
	{
		return match ($this) {
			self::ACCOMMODATION_TYPE => SelectAccommodationTypeTableMap::TABLE_NAME,
			self::AGENCY => AgencyTableMap::TABLE_NAME,
			self::BABYSITTER_STATUS => StatusBabysitterTableMap::TABLE_NAME,
			self::COMPLAINT_STATUS => StatusComplaintTableMap::TABLE_NAME,
			self::COUNTRY => CountryTableMap::TABLE_NAME,
			self::DISEASE => SelectDiseaseTableMap::TABLE_NAME,
			self::DOCUMENT_A1_STATUS => StatusDocumentA1TableMap::TABLE_NAME,
			self::DOCUMENT_STATUS => StatusDocumentTableMap::TABLE_NAME,
			self::DRIVING_LICENCE => SelectDrivingLicenceTableMap::TABLE_NAME,
			self::EDUCATION => SelectEducationTableMap::TABLE_NAME,
			self::FAMILY_STATUS => StatusFamilyTableMap::TABLE_NAME,
			self::FAMILY_TYPE => SelectFamilyProjectTableMap::TABLE_NAME,
			self::GENDER => PohlavieTableMap::TABLE_NAME,
			self::INVOICE_STATUS => StatusFaTableMap::TABLE_NAME,
			self::LANGUAGE => SelectLanguageTableMap::TABLE_NAME,
			self::PARTNER => PartnerTableMap::TABLE_NAME,
			self::PARTNER_STATUS => StatusPartnerTableMap::TABLE_NAME,
			self::PAYMENT_PERIOD => SelectPaymentPeriodTableMap::TABLE_NAME,
			self::PERSON_TYPE => SelectWorkRoleTableMap::TABLE_NAME,
			self::PROPOSAL_STATUS => StatusProposalTableMap::TABLE_NAME,
			self::SMOKER => SelectSmokerTableMap::TABLE_NAME,
			self::TODO_STATUS => StatusTodoTableMap::TABLE_NAME,
			self::TURNUS_STATUS => StatusTurnusTableMap::TABLE_NAME,
			self::USER_ACTIVITY => ActiveTableMap::TABLE_NAME,
			self::WORK_POSITION => SelectWorkPositionTableMap::TABLE_NAME,
			self::WORK_STATUS_STAFF => SelectWorkStatusStaffTableMap::TABLE_NAME,
			self::WORKING_STATUS => SelectWorkingStatusTableMap::TABLE_NAME,
			self::YES_NO => SelectYesNoTableMap::TABLE_NAME,
		};
	}

	/**
	 * @return literal-string
	 */
	public function getLabelColumn(): string
	{
		return match ($this) {
			self::ACCOMMODATION_TYPE => SelectAccommodationTypeTableMap::COL_ACCOMMODATION_TYPE,
			self::AGENCY => AgencyTableMap::COL_NAME,
			self::BABYSITTER_STATUS => StatusBabysitterTableMap::COL_STATUS,
			self::COMPLAINT_STATUS => StatusComplaintTableMap::COL_STATUS,
			self::COUNTRY => CountryTableMap::COL_NAME,
			self::DISEASE => SelectDiseaseTableMap::COL_SLOVAK,
			self::DOCUMENT_A1_STATUS => StatusDocumentA1TableMap::COL_STATUS,
			self::DOCUMENT_STATUS => StatusDocumentTableMap::COL_STATUS,
			self::DRIVING_LICENCE => SelectDrivingLicenceTableMap::COL_SLOVAK,
			self::EDUCATION => SelectEducationTableMap::COL_SLOVAK,
			self::FAMILY_STATUS => StatusFamilyTableMap::COL_STATUS,
			self::FAMILY_TYPE => SelectFamilyProjectTableMap::COL_SLOVAK,
			self::GENDER => PohlavieTableMap::COL_POHLAVIE,
			self::INVOICE_STATUS => StatusFaTableMap::COL_STATUS,
			self::LANGUAGE => SelectLanguageTableMap::COL_SLOVAK,
			self::PARTNER => PartnerTableMap::COL_NAME,
			self::PARTNER_STATUS => StatusPartnerTableMap::COL_STATUS,
			self::PAYMENT_PERIOD => SelectPaymentPeriodTableMap::COL_STATUS,
			self::PERSON_TYPE => SelectWorkRoleTableMap::COL_SLOVAK,
			self::PROPOSAL_STATUS => StatusProposalTableMap::COL_STATUS,
			self::SMOKER => SelectSmokerTableMap::COL_SLOVAK,
			self::TODO_STATUS => StatusTodoTableMap::COL_STATUS,
			self::TURNUS_STATUS => StatusTurnusTableMap::COL_STATUS,
			self::USER_ACTIVITY => ActiveTableMap::COL_STATUS,
			self::WORK_POSITION => SelectWorkPositionTableMap::COL_POSITION,
			self::WORK_STATUS_STAFF => SelectWorkStatusStaffTableMap::COL_CONTRACT,
			self::WORKING_STATUS => SelectWorkingStatusTableMap::COL_SLOVAK,
			self::YES_NO => SelectYesNoTableMap::COL_STATUS,
		};
	}

	/**
	 * By the label, except where the alphabet would make no sense.
	 *
	 * @return literal-string
	 */
	public function getOrder(): string
	{
		return match ($this) {
			self::FAMILY_TYPE => $this->getLabelColumn() . ' DESC',
			self::LANGUAGE => SelectLanguageTableMap::COL_STARS . ' ASC',
			self::USER_ACTIVITY => ActiveTableMap::COL_ID . ' ASC',
			default => $this->getLabelColumn() . ' ASC',
		};
	}
}
