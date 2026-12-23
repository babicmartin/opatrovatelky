<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Stats\StatsOverview;

use App\Model\DTO\Stats\CountryCount;
use App\Model\DTO\Stats\StatusCount;

/**
 * One column of the statistics page: what is counted and which list its items open.
 */
final readonly class StatsSection
{
	/**
	 * @param list<StatusCount> $statusItems
	 * @param list<CountryCount> $countryItems
	 */
	public function __construct(
		public string $title,
		public string $destination,
		public array $statusItems,
		public array $countryItems,
	) {
	}
}
