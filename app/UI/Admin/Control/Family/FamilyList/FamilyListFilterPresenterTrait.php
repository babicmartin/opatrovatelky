<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Family\FamilyList;

use App\Model\Enum\Family\FamilyType;
use App\Model\Query\Family\FamilyListFilter;

/**
 * Reads the filter of the family list and of the project list from the parameters of the page.
 */
trait FamilyListFilterPresenterTrait
{
	/**
	 * @param FamilyType $type decided by the page, never read from the request
	 */
	private function createFamilyListFilter(FamilyType $type): FamilyListFilter
	{
		$firstLetter = $this->getHttpRequest()->getQuery('first-letter');

		return new FamilyListFilter(
			type: $type,
			countryId: $this->getParameter('country') !== null ? (int) $this->getParameter('country') : null,
			statusId: $this->getParameter('status') !== null ? (int) $this->getParameter('status') : null,
			partnerId: $this->getParameter('partner') !== null ? (int) $this->getParameter('partner') : null,
			firstLetter: is_string($firstLetter) && $firstLetter !== '' ? $firstLetter : null,
			city: $this->getParameter('city') !== null ? (string) $this->getParameter('city') : null,
			userId: $this->getParameter('user') !== null ? (int) $this->getParameter('user') : null,
		);
	}
}
