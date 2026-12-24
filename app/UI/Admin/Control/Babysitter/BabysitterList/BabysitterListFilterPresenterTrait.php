<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Babysitter\BabysitterList;

use App\Model\Enum\Babysitter\PersonType;
use App\Model\Query\Babysitter\BabysitterListFilter;

/**
 * Reads the filter of the babysitter list and of the worker list from the parameters of the page.
 */
trait BabysitterListFilterPresenterTrait
{
	/**
	 * @param PersonType $type decided by the page, never read from the request
	 */
	private function createBabysitterListFilter(PersonType $type): BabysitterListFilter
	{
		// These two have a hyphen in the address, so they are not parameters of the action.
		$workingStatus = $this->getHttpRequest()->getQuery('working-status');
		$firstLetter = $this->getHttpRequest()->getQuery('first-letter');

		return new BabysitterListFilter(
			type: $type,
			countryId: $this->getParameter('country') !== null ? (int) $this->getParameter('country') : null,
			languageSkillId: $this->getParameter('language') !== null ? (int) $this->getParameter('language') : null,
			workingStatusId: is_string($workingStatus) && $workingStatus !== '' ? (int) $workingStatus : null,
			genderId: $this->getParameter('gender') !== null ? (int) $this->getParameter('gender') : null,
			drivingLicenceId: $this->getParameter('driver') !== null ? (int) $this->getParameter('driver') : null,
			smokerId: $this->getParameter('smoker') !== null ? (int) $this->getParameter('smoker') : null,
			agencyId: $this->getParameter('agency') !== null ? (int) $this->getParameter('agency') : null,
			statusId: $this->getParameter('status') !== null ? (int) $this->getParameter('status') : null,
			firstLetter: is_string($firstLetter) && $firstLetter !== '' ? $firstLetter : null,
		);
	}
}
