<?php declare(strict_types=1);

namespace App\Model\Enum\Acl;

enum Resource: string
{
	case HOME = 'homepage';
	case BABYSITTER = 'babysitter';
	case BABYSITTER_VIDEO_DELETE = 'babysitterVideoDelete';
	case FAMILY = 'family';
	case FAMILY_DELETE = 'familyDelete';
	case PARTNER = 'partner';
	case AGENCY = 'agency';
	case WORKER = 'worker';
	case PROJECT = 'project';
	case FAMILY_MANAGEMENT = 'familyManagement';
	case WORKER_MANAGEMENT = 'workerManagement';
	case TURNUS = 'turnus';
	case STATS = 'stats';
	case USER_MANAGEMENT = 'userManagement';
	case USER_MANAGEMENT_ADMIN = 'userManagementAdmin';
	case SETTINGS = 'settings';
	case CHANGE_LOG = 'change-log';
	case LOGIN_LOG = 'login-log';
	case COUNTRY = 'country';
	case TODO = 'todo';
	case TODO_VIEW_ALL = 'todoViewAll';
	case TRANSLATION = 'translation';
	case PROPOSAL = 'proposal';
	case MISSING = 'missing-registry';
	case MISSING_MANAGE_ALL = 'missingRegistryManageAll';
	case PARTNER_FAMILY = 'partnerFamily';
	case DELETED_RECORD = 'deleted-record';
}
