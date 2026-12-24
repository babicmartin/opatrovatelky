<?php declare(strict_types=1);

namespace App\Model\Enum\Audit;

/**
 * Form or part of a page the change was made in.
 */
enum ChangeLogContext: string
{
	case BABYSITTER_MAIN = 'babysitter.main';
	case BABYSITTER_ADDRESS = 'babysitter.address';
	case BABYSITTER_EDUCATION = 'babysitter.education';
	case BABYSITTER_HHS = 'babysitter.hhs';
	case BABYSITTER_PROFILE = 'babysitter.profile';
	case BABYSITTER_PDF = 'babysitter.pdf';
	case BABYSITTER_WORK_PROFILE = 'babysitter.workProfile';
	case BABYSITTER_VIDEO = 'babysitter.video';
	case BABYSITTER_IMAGE = 'babysitter.image';
	case BABYSITTER_DOCUMENTS = 'documents.babysitter';
	case FAMILY_SHORT_INFO = 'family.shortInfo';
	case FAMILY_INFO = 'family.info';
	case FAMILY_ADDRESS = 'family.address';
	case FAMILY_DOCUMENTS = 'documents.family';
	case TURNUS = 'turnus.update';
	case TURNUS_STATUS_A1 = 'turnus.statusA1';
	case TURNUS_DOCUMENTS = 'documents.turnus';
	case PROPOSAL = 'proposal.update';
	case TODO = 'todo.update';
	case MISSING_REGISTRY = 'missingRegistry.row';
	case PARTNER = 'partner.update';
	case PARTNER_DOCUMENTS = 'documents.partner';
	case AGENCY = 'agency.update';
	case AGENCY_DOCUMENTS = 'documents.agency';
	case USER_PROFILE = 'user.profile';
	case USER_ACCESS = 'user.access';
	case USER_IMAGE = 'user.image';
	case COUNTRY = 'country.update';
	case COUNTRY_IMAGE = 'country.image';
	case TRANSLATION = 'translation.update';

	public function label(): string
	{
		return match ($this) {
			self::BABYSITTER_MAIN => 'Úvod',
			self::BABYSITTER_ADDRESS, self::FAMILY_INFO => 'Základné informácie',
			self::BABYSITTER_EDUCATION => 'Vzdelanie',
			self::BABYSITTER_HHS => 'Partnerské údaje HHS',
			self::BABYSITTER_PROFILE => 'Profil',
			self::BABYSITTER_PDF => 'PDF',
			self::BABYSITTER_WORK_PROFILE => 'Odborné zameranie',
			self::BABYSITTER_VIDEO => 'Video profilu',
			self::BABYSITTER_IMAGE => 'Fotka',
			self::BABYSITTER_DOCUMENTS,
			self::FAMILY_DOCUMENTS,
			self::TURNUS_DOCUMENTS,
			self::PARTNER_DOCUMENTS,
			self::AGENCY_DOCUMENTS => 'Dokumenty',
			self::FAMILY_SHORT_INFO => 'Krátke informácie',
			self::FAMILY_ADDRESS => 'Adresa a kontakt',
			self::TURNUS => 'Turnus',
			self::TURNUS_STATUS_A1 => 'Status A1',
			self::PROPOSAL => 'Návrh',
			self::TODO => 'Úloha',
			self::MISSING_REGISTRY => 'Neprítomnosť',
			self::PARTNER => 'Partner',
			self::AGENCY => 'Agentúra',
			self::USER_PROFILE => 'Profil používateľa',
			self::USER_ACCESS => 'Prístup používateľa',
			self::USER_IMAGE => 'Fotka používateľa',
			self::COUNTRY => 'Krajina',
			self::COUNTRY_IMAGE => 'Vlajka krajiny',
			self::TRANSLATION => 'Preklad',
		};
	}
}
